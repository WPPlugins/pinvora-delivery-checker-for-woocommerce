<?php
/**
 * Plugin Name: Pinvora – Delivery Checker for WooCommerce
 * Description: Validate delivery availability using PIN codes, display estimated delivery information, and show Cash on Delivery (COD) availability for WooCommerce stores.
 * Version: 1.0.0
 * Author: MysticPlug
 * Text Domain: pinvora-delivery-checker-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.1
 * WC tested up to: 11.3
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

// Core Plugin Constants.
defined( 'PINVORA_VERSION' ) || define( 'PINVORA_VERSION', '1.0.0' );
defined( 'PINVORA_PLUGIN_NAME' ) || define( 'PINVORA_PLUGIN_NAME', 'Pinvora – Delivery Checker for WooCommerce' );
defined( 'PINVORA_PLUGIN_SLUG' ) || define( 'PINVORA_PLUGIN_SLUG', 'pinvora-delivery-checker-for-woocommerce' );
defined( 'PINVORA_PLUGIN_PATH' ) || define( 'PINVORA_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
defined( 'PINVORA_PLUGIN_BASENAME' ) || define( 'PINVORA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
defined( 'PINVORA_PLUGIN_URL' ) || define( 'PINVORA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
defined( 'PINVORA_PLUGIN_FILE' ) || define( 'PINVORA_PLUGIN_FILE', __FILE__ );
defined( 'PINVORA_PLUGIN_PREFIX' ) || define( 'PINVORA_PLUGIN_PREFIX', 'pinvora_' );
defined( 'PINVORA_REQUIRED_PHP_VERSION' ) || define( 'PINVORA_REQUIRED_PHP_VERSION', '7.4.0' );
defined( 'PINVORA_REQUIRED_WP_VERSION' ) || define( 'PINVORA_REQUIRED_WP_VERSION', '6.0.0' );
defined( 'PINVORA_WC_REQUIRED_VERSION' ) || define( 'PINVORA_WC_REQUIRED_VERSION', '7.1.0' );

// 1. PHP Version Compatibility Check (before requiring autoloader).
if ( version_compare( PHP_VERSION, PINVORA_REQUIRED_PHP_VERSION, '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			$plugin_name = PINVORA_PLUGIN_NAME;
			$required    = PINVORA_REQUIRED_PHP_VERSION;
			$current     = PHP_VERSION;
			printf(
				'<div class="notice notice-error"><p><strong>%1$s:</strong> %2$s</p></div>',
				esc_html( $plugin_name ),
				sprintf(
					/* translators: 1: Required PHP version, 2: Current PHP version */
					esc_html__( 'Requires at least PHP version %1$s (you are running version %2$s). Please upgrade your PHP version.', 'pinvora-delivery-checker-for-woocommerce' ),
					esc_html( $required ),
					esc_html( $current )
				)
			);
		}	
	);
	return;
}

// 2. Composer Autoloader Check.
$pinvora_autoloader = PINVORA_PLUGIN_PATH . 'vendor/autoload.php';
if ( ! file_exists( $pinvora_autoloader ) ) {
	add_action(
		'admin_notices',
		function () {
			$plugin_name = PINVORA_PLUGIN_NAME;
			printf(
				'<div class="notice notice-error"><p><strong>%1$s:</strong> %2$s</p></div>',
				esc_html( $plugin_name ),
				esc_html__( 'Autoloader is missing. If you installed this plugin from source, please run composer install.', 'pinvora-delivery-checker-for-woocommerce' )
			);
		}
	);
	return;
}
require $pinvora_autoloader;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use Pinvora\App\Helpers\Plugins;
use Pinvora\App\Route;
use Pinvora\App\Setup;

// 3. Declare WooCommerce HPOS compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( FeaturesUtil::class ) ) {
			FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

if ( ! class_exists( Setup::class ) ) {
	return;
}

// 4. Register activation, deactivation, and uninstall lifecycle hooks.
Setup::init();

// 5. Initialize the plugin on 'plugins_loaded' after verifying dependencies.
add_action(
	'plugins_loaded',
	function () {
		if ( Plugins::checkDependencies() ) {
			Route::init();
		}
	}
);
