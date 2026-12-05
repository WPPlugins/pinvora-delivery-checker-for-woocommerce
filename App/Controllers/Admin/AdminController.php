<?php

namespace Pinvora\App\Controllers\Admin;

defined('ABSPATH') || exit;

use Pinvora\App\Helpers\Constants;
use Pinvora\App\Controllers\Controller;
use Pinvora\App\Helpers\Common;
use Pinvora\App\Helpers\Label;
use Pinvora\App\Helpers\Util;

class AdminController implements Controller
{
	/**
	 * Hook suffix for the Pinvora admin menu page returned by add_menu_page().
	 *
	 * @var string
	 */
	private static $menu_hook = '';

	/**
	 * Register admin hooks and asset enqueues.
	 *
	 * @return void
	 */
	public static function register()
	{
		add_action('admin_menu', [self::class, 'addMenu']);
		add_action('admin_enqueue_scripts', [self::class, 'adminScripts']);
	}

	/**
	 * Add Pinvora admin menu in WordPress dashboard.
	 *
	 * @return void
	 */
	public static function addMenu()
	{
		if (! Common::hasAdminPrivilege()) {
			return;
		}

		$page_title = __('Pinvora', 'pinvora-delivery-checker-for-woocommerce');
		$menu_title = __('Pinvora', 'pinvora-delivery-checker-for-woocommerce');
		$slug       = defined('PINVORA_PLUGIN_SLUG') ? PINVORA_PLUGIN_SLUG : 'pinvora-delivery-checker-for-woocommerce';

		self::$menu_hook = add_menu_page(
			$page_title,
			$menu_title,
			'manage_woocommerce',
			$slug,
			[self::class, 'render'],
			'dashicons-location-alt',
			57
		);
	}

	/**
	 * Render the Pinvora admin dashboard wrapper template.
	 *
	 * @return void
	 */
	public static function render()
	{
		$plugin_path   = PINVORA_PLUGIN_PATH;
		$template_path = $plugin_path . 'App/Views/Admin/main.php';
		Util::renderTemplate($template_path, [], true);
	}

	/**
	 * Enqueue admin scripts and styles exclusively on the Pinvora page.
	 *
	 * @param string $hook_suffix The current admin screen hook suffix.
	 * @return void
	 */
	public static function adminScripts($hook_suffix = '')
	{
		if (! Common::hasAdminPrivilege()) {
			return;
		}

		if (empty(self::$menu_hook) || $hook_suffix !== self::$menu_hook) {
			return;
		}

		$plugin_path = PINVORA_PLUGIN_PATH;
		$plugin_url  = PINVORA_PLUGIN_URL;
		$version     = defined('PINVORA_VERSION') ? PINVORA_VERSION : '1.0.0';

		$css_path = $plugin_path . 'assets/admin/css/admin.css';
		if (file_exists($css_path)) {
			wp_enqueue_style(
				'pinvora-admin-css',
				$plugin_url . 'assets/admin/css/admin.css',
				[],
				$version
			);
		}

		// Check if compiled React bundle exists
		$bundle_path = $plugin_path . 'assets/admin/dist/main.bundle.js';
		$bundle_url  = $plugin_url . 'assets/admin/dist/main.bundle.js';
		$style_path  = $plugin_path . 'assets/admin/dist/main.css';
		$style_url   = $plugin_url . 'assets/admin/dist/main.css';

		$style_ver  = file_exists($style_path) ? $version . '.' . filemtime($style_path) : $version;
		$bundle_ver = file_exists($bundle_path) ? $version . '.' . filemtime($bundle_path) : $version;

		if (file_exists($style_path)) {
			wp_enqueue_style(
				'pinvora-admin-bundle-css',
				$style_url,
				[],
				$style_ver
			);
		}

		if (file_exists($bundle_path)) {
			$asset_file = $plugin_path . 'assets/admin/dist/main.bundle.asset.php';
			$asset      = file_exists($asset_file)
				? require $asset_file
				: ['dependencies' => ['wp-element'], 'version' => $bundle_ver];

			wp_enqueue_script(
				'pinvora-admin-app',
				$bundle_url,
				$asset['dependencies'],
				$asset['version'],
				true
			);

			$localized_data = self::getLocalizedAdminData();

			wp_localize_script(
				'pinvora-admin-app',
				'pinvoraAdminData',
				$localized_data
			);
		}
	}

	/**
	 * Prepare localized data object for the React admin interface.
	 *
	 * @return array
	 */
	public static function getLocalizedAdminData()
	{
		$current_user = wp_get_current_user();
		$plugin_name  = defined('PINVORA_PLUGIN_NAME') ? PINVORA_PLUGIN_NAME : 'Pinvora – Delivery Checker for WooCommerce';
		$plugin_slug  = defined('PINVORA_PLUGIN_SLUG') ? PINVORA_PLUGIN_SLUG : 'pinvora-delivery-checker-for-woocommerce';
		$version      = defined('PINVORA_VERSION') ? PINVORA_VERSION : '1.0.0';
		$is_pro       = defined('PINVORA_PRO_VERSION');

		return [
			'ajaxUrl'     => admin_url('admin-ajax.php'),
			'nonce'       => Common::createNonce(),
			'pluginName'  => $plugin_name,
			'pluginSlug'  => $plugin_slug,
			'version'     => $version,
			'isProActive' => $is_pro,
			'adminUser'   => $current_user->exists() ? $current_user->user_login : 'admin',
			'adminEmail'  => $current_user->exists() ? $current_user->user_email : get_option('admin_email'),
			'storeUrl'    => function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/'),
			'labels'      => Label::getAdminLabels(),
		];
	}
}
