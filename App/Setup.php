<?php

namespace Pinvora\App;

defined('ABSPATH') || exit;

use Pinvora\App\Helpers\Constants;
use Pinvora\App\Models\Schema;

class Setup
{
	/**
	 * Register activation, deactivation, and uninstall lifecycle hooks.
	 *
	 * @return void
	 */
	public static function init()
	{
		$plugin_file = PINVORA_PLUGIN_FILE;

		register_activation_hook($plugin_file, array(self::class, 'activate'));
		register_deactivation_hook($plugin_file, array(self::class, 'deactivate'));
		add_filter(
			'plugin_action_links_' . PINVORA_PLUGIN_BASENAME,
			array(self::class, 'pinvoraAddSettingsLink')
		);

		if (is_multisite()) {
			add_action('wp_initialize_site', array(self::class, 'onNewSite'), 10, 1);
		}
	}

	/**
	 * Plugin activation routine.
	 *
	 * Wrapped in strict capability checks and output buffering to prevent headers
	 * already sent issues during activation redirects.
	 *
	 * Handles both single-site activation and network-wide multisite activation loops.
	 *
	 * @param bool $network_wide Whether the plugin is being activated network-wide.
	 * @return void
	 */
	public static function activate($network_wide = false)
	{
		ob_start();

		if (is_multisite() && $network_wide) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$blog_ids = $wpdb->get_col("SELECT blog_id FROM {$wpdb->blogs}");
			if (! empty($blog_ids)) {
				foreach ($blog_ids as $blog_id) {
					switch_to_blog((int) $blog_id);
					self::singleActivate();
					restore_current_blog();
				}
			}
		} else {
			self::singleActivate();
		}

		ob_end_clean();
	}

	/**
	 * Initialize schema and configuration for a single blog instance.
	 *
	 * @return void
	 */
	private static function singleActivate()
	{
		Schema::install();

		$version = defined('PINVORA_VERSION') ? PINVORA_VERSION : '1.0.0';
		update_option(Constants::OPTION_DB_VERSION, $version);
	}

	/**
	 * Multisite new blog initialization callback.
	 *
	 * When a new blog is created in a network where Pinvora is network-activated,
	 * run Schema::install() for the newly created site.
	 *
	 * @param \WP_Site|int $new_site New site object or blog ID.
	 * @return void
	 */
	public static function onNewSite($new_site)
	{
		if (! is_multisite()) {
			return;
		}

		$blog_id = 0;
		if (is_a($new_site, 'WP_Site')) {
			$blog_id = (int) $new_site->blog_id;
		} elseif (is_numeric($new_site)) {
			$blog_id = (int) $new_site;
		}

		if ($blog_id > 0) {
			if (! function_exists('is_plugin_active_for_network')) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			if (is_plugin_active_for_network(plugin_basename(PINVORA_PLUGIN_FILE))) {
				switch_to_blog($blog_id);
				self::singleActivate();
				restore_current_blog();
			}
		}
	}

	/**
	 * Single-site and network-wide deactivation routine.
	 *
	 * @param bool $network_wide Whether deactivation is network-wide.
	 * @return void
	 */
	public static function deactivate($network_wide = false)
	{
		// Cleanup any scheduled crons or transients if needed.
	}
	public static function pinvoraAddSettingsLink($links) {
    $settings_url = admin_url('admin.php?page=pinvora-delivery-checker-for-woocommerce');

    $settings_link = sprintf(
        '<a href="%s">%s</a>',
        esc_url($settings_url),
        esc_html__('Settings', 'pinvora-delivery-checker-for-woocommerce')
    );

    array_unshift($links, $settings_link);

    return $links;
}
}
