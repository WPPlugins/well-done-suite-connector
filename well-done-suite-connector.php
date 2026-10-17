<?php
/**
 * Plugin Name:       Well Done Suite Connector
 * Plugin URI:        https://welldonesuite.com/wordpress-connector/
 * Description:       Connect this WordPress site to your Well Done Suite console — one place to run, understand and grow your business.
 * Version:           0.6.4.1
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Author:            Well Done Suite Ltd
 * Author URI:        https://welldonesuite.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       well-done-suite-connector
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WELLDOSU_VERSION', '0.6.4.1' );
define( 'WELLDOSU_FILE', __FILE__ );
define( 'WELLDOSU_DIR', plugin_dir_path( __FILE__ ) );

// Both hosts may be defined in wp-config.php to point the connector at a staging service.
if ( ! defined( 'WELLDOSU_API_BASE' ) ) {
	define( 'WELLDOSU_API_BASE', 'https://api.welldonesuite.com' );
}
if ( ! defined( 'WELLDOSU_CONSOLE_BASE' ) ) {
	define( 'WELLDOSU_CONSOLE_BASE', 'https://app.welldonesuite.com' );
}

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( ! str_starts_with( $class_name, 'Welldosu_Connector' ) ) {
			return;
		}
		$file = WELLDOSU_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'Welldosu_Connector', 'activate' ) );

add_action( 'plugins_loaded', array( 'Welldosu_Connector', 'boot' ) );
