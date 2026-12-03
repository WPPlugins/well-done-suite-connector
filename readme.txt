=== Well Done Suite Connector ===
Contributors: welldonesuite
Tags: woocommerce, orders, forms, customer portal, business
Requires at least: 6.3
Tested up to: 7.1
Stable tag: 0.6.10
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run your pages, WooCommerce products and shop orders from the Well Done Suite console, and add console-built forms to any page.

== Description ==

Well Done Suite is a hosted console a business runs its day from: enquiries, quotes, invoices, support requests, bookings and the website. This plugin connects a WordPress site to it, so the site and its WooCommerce shop are managed in the same place as the rest of the work.

= What the console can do with your site =

* **Pages and posts.** Read posts, pages and other public content types, create and update them, and move them to the trash.
* **WooCommerce catalogue.** Read products and variations, create draft products — including hidden virtual products that stand for services sold through quotes and bookings — and update names, descriptions, prices, SKU, stock, status, categories, tags, images and their alt text, attributes, cross-sells, upsells, bundles and the SEO title and description.
* **Shop orders.** See WooCommerce orders next to the orders kept in the console and move them along: change the status, add order notes and record tracking. WooCommerce sends its usual customer emails. An order taken in the console, such as a trade-counter sale, can come to the shop as a WooCommerce order with the console's order and invoice numbers, and is marked paid on both sides when it is paid on either.
* **Media.** Add images and PDF files to the media library.
* **Forms.** Place enquiry forms, bookings, reservations and quote calculators built in the console on any page with the `[welldosu_form slug="…"]` shortcode.
* **Customer portal.** Optional and off by default. Choose the Well Done Suite customer portal, which My Account links to, or your own My Account page connected to Well Done Suite, which shows a customer's shop orders next to the quotes, invoices, support requests and bookings the business keeps in the console. Sign-in, registration and passwords stay in WordPress.

= What it never does =

The connector answers a fixed set of REST endpoints and nothing else. It never:

* creates, reads or changes other WordPress users;
* changes WordPress settings;
* installs, activates or updates plugins or themes, or downloads and runs code;
* refunds, reprices or deletes orders, or creates any order other than the shop's copy of one taken in the console;
* deletes anything permanently. Content can only go to the trash, and products and variations are never deleted.

Every change is checked against the WordPress permissions of the administrator who approved the connection. The connector does not log in as that administrator or anyone else. New content is attributed to them; existing content keeps its author.

= Two screens under Settings =

* **Well Done Suite** connects or disconnects the site and chooses how your customers get the customer portal.
* **Well Done Suite — Overview** lists every REST endpoint, the data it returns and how it is protected.

Nothing is sent anywhere until an administrator clicks **Connect to Well Done Suite**.

== External services ==

This plugin connects to Well Done Suite, a hosted service operated by Well Done Suite Ltd. The service is required: connecting the site to it is the plugin's only purpose.

**Pairing.** When an administrator clicks Connect, the browser opens `https://app.welldonesuite.com/wp-connect` with the site address, a WordPress administrator return address and a random, single-use code that expires after five minutes. The administrator signs in to Well Done Suite and approves the connection. `https://api.welldonesuite.com` then sends a tenant identifier and a site-specific shared secret to the site's `POST /wp-json/wds/v1/pair` endpoint. WordPress accepts them only when the code is valid and unused and the administrator who started pairing still has the `manage_options` capability.

**Signed requests.** After pairing, the service sends HTTPS requests to the connector's endpoints. Each carries a current timestamp and an HMAC-SHA256 signature made with the shared secret, and every write is locked against replay. Depending on the console screen in use, the service receives:

* The connector, WordPress, PHP and WooCommerce versions, and which features the site supports.
* Content from public, REST-enabled post types: title, body, excerpt, status, author ID, dates and address, including drafts and private or trashed items when a signed request asks for them.
* The site name, tagline, address, language, time zone, date and time format and first day of the week.
* The login, display name, roles and a fixed list of permission flags of the administrator who approved the connection (no email address).
* With WooCommerce active, the product catalogue (names, descriptions, SKUs, prices, stock, categories, tags, images with alt text, variations, attributes, cross-sells, upsells, bundles, SEO titles and descriptions, and addresses) and orders. Order data includes order and customer identifiers, status, totals, payment-method labels, billing and delivery name, company, address, phone number and email address, the delivery method the customer chose, line items, dates (including the date paid), customer notes, order notes and tracking, and for an order taken in the console its Well Done Suite order and invoice numbers, but never payment card, bank-account or gateway credential data.

The service can also save the cookie notice settings and publish a privacy & cookies notice page (see Cookie notice below), create and update content, move content to the trash, create draft products, update product details, upload an image or PDF to the media library, make the shop's copy of an order taken in the console, and change an order's status, mark it paid, add an order note or record its tracking. A product image given as a web address outside the site is downloaded by WordPress into the media library, using WordPress's own safe download and image checks, and reused afterwards. An optional idempotency key lets the service safely retry a successful write for up to 24 hours.

**Disconnecting.** When the administrator clicks Disconnect, the plugin sends the tenant identifier and a signed revocation request to `https://api.welldonesuite.com`, then deletes the local connection credentials.

**Forms.** Only pages that contain the `[welldosu_form slug="…"]` shortcode are affected:

* When such a page is shown, WordPress asks `https://api.welldonesuite.com/m/{tenant identifier}/{form name}/status` whether the form is switched on. Only the tenant identifier and the form name are sent. The answer is cached for five minutes.
* The visitor's browser loads the form in an iframe from `https://api.welldonesuite.com/m/{tenant identifier}/{form name}`, together with the address of the page the form is on so the site owner can see where a submission came from. Like any web request, this sends the visitor's IP address and browser details to the service.
* When the visitor sends the form, the answers they typed — which may include their name, email address, phone number, message, a chosen appointment time and a consent choice — are sent to Well Done Suite and stored for the site owner. The IP address is used, as a keyed hash, only to limit repeated submissions. The service emails the site owner and, if the site owner switched it on, sends the visitor a confirmation email.

**Cookie notice.** Off by default. Only when the business switches it on in the console under Settings → Privacy:

* The notice is shown to visitors who have not answered it yet. Their answer is kept in a `welldosu_consent` cookie in their own browser: a random identifier, the purposes they accepted and the time.
* The visitor's browser sends that random identifier, the purposes they accepted and the path of the page to this site's `POST /wp-json/welldosu/v1/consent`. WordPress passes them on, with the wording the notice showed and the page address, to `https://api.welldonesuite.com/v1/connector/outbox` as a request signed with the shared secret, where they are kept in the business's consent log. No name, email address or IP address is sent.
* The console can publish a privacy & cookies notice page written for the business and set it as the site's privacy policy page. A page the connector did not create is never changed.

**Customer portal.** Off by default. Only when an administrator chooses one of the two options under Settings → Well Done Suite (the Well Done Suite customer portal, or their own My Account page connected to Well Done Suite) and the business has the portal switched on in the console:

* WordPress asks `https://api.welldonesuite.com/v1/p/{tenant identifier}/connector-config` for the portal design, the address of the hosted portal and whether the portal is switched on. This signed request sends the My Account page address, the plugin version, whether WooCommerce is active and which of the two options was chosen. The answer is cached for five minutes. With the first option, My Account gets a menu item and one sentence linking to the hosted portal; nothing else is sent or changed.
* When a signed-in customer opens My Account with the second option, their browser asks this site's `POST /wp-json/welldosu/v1/portal/handoff` for a token signed with the shared secret. It contains the tenant identifier, the customer's WordPress user ID, email address and display name, and whether this site can prove the customer reads that mailbox (they set their password through the link e-mailed to that address), and expires after two minutes; the service accepts it once. When this site cannot prove it, the portal asks the customer a quick question before it shows anything. The browser exchanges it at `https://api.welldonesuite.com/v1/p/{tenant identifier}/auth/wp-handoff` for a portal session and then loads that customer's own records — shop orders (read from this site through the signed orders endpoint, narrowed to that customer), quotes, invoices, support requests and bookings — from `https://api.welldonesuite.com/v1/p/…`. Like any web request this sends the customer's IP address and browser details.
* Support requests and replies the customer writes in the portal, and a quote they accept there, are sent to Well Done Suite and kept for the site owner.
* Customers who are not signed in see a sign-in form that posts to this site's `POST /wp-json/welldosu/v1/portal/login` (WordPress's `wp_signon()`), and, when WooCommerce allows registration on My Account, a registration form that posts to `POST /wp-json/welldosu/v1/portal/register` (WooCommerce's `wc_create_new_customer()`). Neither sends anything to Well Done Suite; passwords never leave WordPress.

**Google Analytics 4 tag.** Off by default. Only when the business enters its GA4 measurement ID in the console and switches the tag on:

* The connector's own `assets/analytics/analytics.js` loads Google's tag, `https://www.googletagmanager.com/gtag/js?id={measurement ID}`, in the visitor's browser. Google then receives the pages visited and the usual browser details, including the visitor's IP address, and sets its analytics cookies. This data goes to the business's own Google Analytics property, not to Well Done Suite.
* When the connector's cookie notice is switched on and lists analytics, nothing is loaded until the visitor accepts analytics.
* If Site Kit by Google, MonsterInsights or ExactMetrics already adds a Google tag, the connector adds nothing.
* Google's [Terms of Service](https://policies.google.com/terms) and [Privacy Policy](https://policies.google.com/privacy) apply.

Apart from Google's tag described above, which loads only while the business has switched it on, the plugin loads no remote scripts or stylesheets into WordPress. Its only front-end files are its own `assets/css/mechanism.css` and `assets/js/mechanism-frame.js`, which fits the form frame to the height the form reports, `assets/analytics/analytics.js` while the tag is on, and — only on My Account with the customer portal switched on — `assets/portal/portal.js` and `assets/portal/portal.css`.

The service never receives WordPress passwords or password hashes, other users' details, payment card or bank-account data, private keys, gateway credentials or WordPress options other than those listed above.

* [Well Done Suite service](https://welldonesuite.com/)
* [Connector documentation](https://welldonesuite.com/wordpress-connector/)
* [Terms of Service](https://welldonesuite.com/terms-conditions/)
* [Privacy Notice](https://welldonesuite.com/privacy-notice/)

== Source code ==

`assets/portal/portal.js` and `assets/portal/portal.css` are compiled. Their complete, readable source is shipped in `assets/portal/src/`. The build bundles `assets/portal/src/portal/embed.jsx` with React 18.3.1 into one script and one stylesheet, using Vite 6.4.3 with @vitejs/plugin-react 4.3.4 in library mode with IIFE output. Every other file in the plugin is shipped as written.

== Installation ==

1. Install and activate Well Done Suite Connector.
2. Go to **Settings → Well Done Suite**.
3. Click **Connect to Well Done Suite**.
4. Sign in to Well Done Suite and approve the named WordPress site.
5. Continue in the Well Done Suite console. If the business has no active access yet, its owner can start the free 14-day trial or choose a monthly or annual plan there.

To disconnect, return to the same screen and click **Disconnect**.

== Frequently Asked Questions ==

= Is a Well Done Suite account required? =

Yes, to connect the site. The Overview screen works without a connection and explains every endpoint and data category.

= Can the console install or activate plugins? =

No. The connector neither downloads nor runs code from Well Done Suite or any other server, and has no way to install, activate, update or remove plugins or themes.

= Can the console create administrators or change users? =

No. The connector has no user endpoints. The only user it reports on is the administrator who approved the connection, and only their login, display name, roles and a fixed list of permission flags.

= Can the console change WordPress settings? =

No. The settings endpoint is read-only and returns only the site name, tagline, address, language, time zone, date and time format and first day of the week.

= Can the console change content? =

Yes. It can create and update posts, pages and other public, REST-enabled content, and move them to the trash. WordPress checks the permissions of the administrator who approved the connection before every change. Permanent deletion is not available: if the WordPress trash is disabled, the connector refuses to delete and leaves the content in place.

= What can it change in WooCommerce? =

It can create draft products and update existing products and their listed variations: name, descriptions, prices, SKU, stock, status, categories, tags, images and their alt text, attributes, cross-sells, upsells, bundles and the SEO title and description. Publishing needs the administrator to be allowed to publish products. It never deletes products or variations.

For orders it can set the status to pending payment, on hold, processing, completed or cancelled, add an order note and record a tracking number and link. Status changes go through WooCommerce, so its customer emails and stock changes happen as they do in wp-admin; a note for the customer is emailed by WooCommerce. Each change needs the administrator to be allowed to edit shop orders. It never refunds, reprices or deletes orders, and refunded or failed orders stay as the payment provider left them.

It can also make the shop's copy of an order taken in the console, such as a trade-counter sale, and mark it paid when it is paid in the console. Such an order has the console's prices and total and its order and invoice numbers; its stock is marked as already reduced, because the console counted it, so WooCommerce never reduces, restores or adjusts stock for it, and WooCommerce sends no e-mail about it. The same console order sent twice makes one order.

= Does the plugin execute AI-generated code? =

No. Assistance in the hosted console can propose a change, but this plugin only accepts its fixed REST endpoints. It never evaluates PHP, JavaScript, SQL or shell commands it receives.

= Does the plugin add anything to the public site? =

Only where a site editor adds the `[welldosu_form]` shortcode, on the WooCommerce My Account page when the customer portal is switched on, and a cookie notice when the business switches it on in the console. A shortcode page shows a Well Done Suite form in an iframe (see External services). Everywhere else the plugin adds nothing to the public site: no block, no tracking script and no other visitor-facing output. The cookie notice records an answer; it does not load any tracking itself. While a form is switched off, visitors see nothing and editors see a short note.

= How do I switch the customer portal on or off? =

Under Settings → Well Done Suite, choose **The Well Done Suite customer portal** (customers open it at its own address, and My Account gets a link to it) or **My own customer portal, connected to Well Done Suite** (My Account shows the portal), then Save. **Use the standard account page** switches it off. While the portal is off in the console, or if the service cannot be reached, My Account shows the standard WooCommerce page. Adding `?welldosu_classic=1` to the My Account address always shows the standard page.

= Connecting says "Connection request expired". What now? =

The one-time code created when you click Connect lasts five minutes. Go back to Settings → Well Done Suite, click Connect again and finish the approval straight away.

= What happens when the site is disconnected? =

The local tenant identifier, shared secret and administrator reference are deleted, and the service is told to forget the connection. Signed requests then fail.

= Does it support multisite? =

Each site in a network can be connected separately. Network-wide connection is not supported. Uninstalling removes the connector's data from every site.

== Screenshots ==

1. Settings → Well Done Suite before the site is connected.
2. Approving the connection in Well Done Suite.
3. The connected site, with the choice of customer portal.
4. Settings → Well Done Suite — Overview: every endpoint, the data it returns and how it is protected.

== Credits ==

The settings screens use the Onest typeface, © 2021 The Onest Project Authors, licensed under the SIL Open Font License 1.1 (`assets/fonts/OFL.txt`).

== Changelog ==

= 0.6.10 =
* Fix: a shop order now says how much of it was given back, and how much of that was VAT. The order total stays the original amount. A partial return leaves the order processing or completed, so without this the console counted the whole order.

= 0.6.9 =
* An order taken in the console, such as a trade-counter sale, comes to the shop as a WooCommerce order through the new signed `POST /wds/v1/orders`. It carries the console's order number and invoice number as meta (`_welldosu_order_id`, `_welldosu_invoice_ref`) and in its customer note, and the console's prices and total. The same console order sent again returns the order already made.
* Its stock is marked as already reduced before its status is set, and WooCommerce never reduces, restores or adjusts stock for it: the console counted the sale and tells the shop what it may sell. WooCommerce sends no e-mail about it. The customer hears from the console only when a rule, the invoice or a person sends them something.
* `PATCH /wds/v1/orders/{id}` takes `paid: true`: an order paid in the console is marked paid here, through WooCommerce's payment complete when it was waiting for payment.
* Orders now say when they were paid (`date_paid`), each line's variation and SKU, and for an order taken in the console its order and invoice numbers. The capabilities reply says `order_create: true`.

= 0.6.8 =
* A product category or tag renamed in the console is renamed in WooCommerce too, and keeps its address (slug), description and parent category. Before, the console's products moved to a new category with the new name and the old one stayed behind, empty.
* A category or tag deleted in the console is deleted in WooCommerce too. Its products keep everything else. WooCommerce's default category is never deleted.
* New signed endpoints `PATCH` and `DELETE /wds/v1/terms/{taxonomy}` (product categories and tags only), listed on Settings → Well Done Suite — Overview. The capabilities reply says `product_terms: true`.

= 0.6.7 =
* Fix: the console now gets each shop order's delivery address and the delivery method the customer chose and paid for, so the packer can see where it goes and book that courier. Before, it saw only the billing town and postcode and no delivery method.
* Fix: an order note about tracking is added only when the tracking actually changes. Packing an order without a courier no longer adds a "Tracking removed" note to an order that never had tracking.

= 0.6.6 =
* The customer portal is one choice of two under Settings → Well Done Suite: the Well Done Suite customer portal (customers open it at its own address, and My Account stays as it is and gets a link to it), or your own customer portal, connected to Well Done Suite (My Account shows the portal). The plugin tells the service which you chose, so there is no second switch in the console. A site that had the portal switched on keeps it, as the second choice.
* The signed hand-off to the portal says a customer's email address is verified only when this site can prove it: the customer set their password through the link WordPress or WooCommerce e-mailed to it, and the address has not changed since. Otherwise the portal asks the customer a quick question before it shows anything. A shop can assert verification another way with the `welldosu_portal_email_verified` filter.
* The portal on My Account is rebuilt with the current design and shows the quick question first for a customer whose address is not verified.
* The Google Analytics 4 tag now tells Google when a visitor accepts or withdraws analytics in the cookie notice. Before, when another Google tag on the site (Google Ads, say) started with consent refused, visits counted after Accept never reached the reports.

= 0.6.5 =
* Google Analytics 4 tag: set the measurement ID in the console and the connector adds Google's tag to this site. When the connector's cookie notice asks about analytics, the tag waits until the visitor accepts. If Site Kit, MonsterInsights or ExactMetrics already adds a Google tag, nothing is added, so no visit is counted twice.
* New signed endpoint `GET` and `PUT /wds/v1/analytics/tag`, listed on Settings → Well Done Suite — Overview.

= 0.6.4.1 =
* Fix: saving the cookie notice in the console, or publishing the privacy notice page, now clears the site's page cache (LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache or SiteGround Optimizer), so visitors see the change straight away instead of the page from before it.

= 0.6.4 =
* The cookie notice can be set in the console under Settings → Privacy and is shown on this site by the connector: its wording, buttons and position, and whether the theme's own notice is switched off. Each visitor's answer goes to the business's consent log with the words they were shown.
* The console can publish a privacy & cookies notice page and set it as the privacy policy page. A page the connector did not make — your terms, say — is never overwritten; a new page is created.
* New signed endpoints `GET /wds/v1/privacy`, `PUT /wds/v1/privacy/banner` and `POST /wds/v1/privacy/notice`, and the public `POST /welldosu/v1/consent`. All are listed on Settings → Well Done Suite — Overview.
* Where the Well Done Suite plugin or the Well Done Suite Website plugin already shows a notice, the connector's stays off.

= 0.6.3 =
* Fix: when the console sends a specification to a variable product, the response now names each attribute that was left unchanged because the product's variations are built from it, so the console can show it. Attributes whose values already match are not reported.

= 0.6.2 =
* Fix: saving a specification on a variable product no longer replaces the attributes its variations are built from, and no longer takes the site down when a SKU is already used by one of those variations. The rest of the update still saves, and the response lists anything that was left unchanged.

= 0.6.1 =
* Product updates from the console can now set cross-sells and upsells (by SKU), attributes — shared attributes for the ones shoppers filter by, product-only attributes for the rest of the specification — the SEO title and meta description, alt text on the product's images, and a bundle of products with a discount. Attributes that make variations are never changed.
* The SEO title and description are kept in the connector’s own product fields, and also written to Yoast SEO, Rank Math or SEOPress when that plugin is active. Other plugins’ fields are never touched while they are inactive. With no SEO plugin active, the connector prints the title and description on the product page itself.
* A product read now includes its cross-sells, upsells, attributes, SEO fields and bundle, so the console can tell what the shop already holds.
* New shared attributes and attribute values are created only when the administrator who connected the site may manage WooCommerce and product terms.

= 0.6.0 =
* Shop orders can be moved along from the console: status (pending payment, on hold, processing, completed or cancelled), order notes and tracking, through the new signed `PATCH /wds/v1/orders/{id}`. Status changes go through WooCommerce, so its customer emails and stock changes happen as in wp-admin. Each change needs the administrator who connected the site to be allowed to edit shop orders. Orders are still never created, refunded, repriced or deleted.
* One order now comes with its order notes, and every order with the tracking recorded in the console.
* The suggested privacy-policy text and the Overview screen now list every site setting the connector reads, including the time format and the first day of the week.

Earlier versions are listed in `changelog.txt`.

== Upgrade Notice ==

= 0.6.10 =
A partly refunded shop order now tells the console how much was given back. Your connection is kept.

= 0.6.9 =
Orders taken in the console, such as trade-counter sales, can go to your shop as WooCommerce orders and are marked paid on both sides. Your connection is kept.

= 0.6.8 =
Categories and tags renamed or deleted in the console change in WooCommerce too, instead of leaving empty ones behind. Your connection is kept.

= 0.6.7 =
The console sees where each shop order goes and how the customer chose to have it sent. Your connection is kept.

= 0.6.6 =
The customer portal becomes one choice of two on Settings → Well Done Suite, and customers whose email this site cannot prove get a quick question first. The Google Analytics 4 tag now counts visitors who accept analytics. Your connection is kept.

= 0.6.5 =
Lets the console put your Google Analytics 4 tag on this site. Nothing changes until the tag is switched on in the console. Your connection is kept.

= 0.6.4.1 =
The cookie notice and privacy page show to visitors as soon as they are saved, even behind a page cache. Your connection is kept.

= 0.6.4 =
Lets the console show a cookie notice on this site and publish a privacy notice page. Nothing changes on the site until the notice is switched on in the console. Your connection is kept.

= 0.6.3 =
Makes the console tell you which specification attributes were kept as they are on a variable product. Your connection is kept.

= 0.6.2 =
Fixes a critical error when the console saved specification attributes onto a variable product, and keeps the attributes that define its variations.

= 0.6.1 =
Lets the console write a product's cross-sells, upsells, specification and filter attributes, SEO title and description, image alt text and bundle. Your connection is kept.

= 0.6.0 =
Lets the console change a shop order's status, add order notes and record tracking, checked against the permissions of the administrator who connected the site. Orders are still never created, refunded or deleted. Your connection is kept.
