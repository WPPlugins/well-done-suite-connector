<?php
/**
 * Customer portal in place of the WooCommerce account screens (Welldosu_Connector_Portal).
 *
 * The plugin's own assets/portal/portal.js renders into this element. Without JavaScript the link
 * leads to the standard WooCommerce account page.
 *
 * @package Welldosu_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$welldosu_classic = add_query_arg( 'welldosu_classic', '1', (string) wc_get_page_permalink( 'myaccount' ) );
?>
<div id="wds-portal-root" class="welldosu-portal">
	<noscript>
		<p>
			<?php
			printf(
				/* translators: %s: link to the standard account page */
				esc_html__( 'Your account needs JavaScript. You can also use the %s.', 'well-done-suite-connector' ),
				'<a href="' . esc_url( $welldosu_classic ) . '">' . esc_html__( 'standard account page', 'well-done-suite-connector' ) . '</a>'
			);
			?>
		</p>
	</noscript>
</div>
