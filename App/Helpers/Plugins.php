<?php

namespace Pinvora\App\Helpers;

defined( 'ABSPATH' ) || exit;

class Plugins {

	/**
	 * Track whether an admin notice has already been queued to prevent duplicates.
	 *
	 * @var bool
	 */
	private static $notice_registered = false;

	/**
	 * Pending dependency notice configuration.
	 *
	 * @var array|null
	 */
	private static $pending_notice = null;

	/**
	 * Verify all system and plugin dependencies.
	 *
	 * Fails gracefully without throwing fatals or exiting. If any dependency
	 * is unmet, queues a translatable admin notice and returns false.
	 *
	 * @return bool True if all dependencies are satisfied.
	 */
	public static function checkDependencies(): bool {
		$php_version = defined( 'PINVORA_REQUIRED_PHP_VERSION' ) ? PINVORA_REQUIRED_PHP_VERSION : '7.4.0';
		$wp_version  = defined( 'PINVORA_REQUIRED_WP_VERSION' ) ? PINVORA_REQUIRED_WP_VERSION : '6.0.0';
		$wc_version  = defined( 'PINVORA_WC_REQUIRED_VERSION' ) ? PINVORA_WC_REQUIRED_VERSION : '7.1.0';

		if ( ! self::isPHPCompatible() ) {
			self::queueNotice( 'php', $php_version, 'error' );
			return false;
		}

		if ( ! self::isWordPressCompatible() ) {
			self::queueNotice( 'wp', $wp_version, 'error' );
			return false;
		}

		if ( ! self::isWooCommerceActive() ) {
			self::queueNotice( 'wc_missing', '', 'warning' );
			return false;
		}

		if ( ! self::isWooCompatible() ) {
			self::queueNotice( 'wc_version', $wc_version, 'error' );
			return false;
		}

		return true;
	}

	/**
	 * Queue an admin dependency notice to be formatted and rendered inside admin_notices.
	 *
	 * @param string $issue Issue identifier ('php', 'wp', 'wc_missing', 'wc_version').
	 * @param string $version Required version string if applicable.
	 * @param string $type Notice severity type ('error', 'warning').
	 * @return void
	 */
	private static function queueNotice( string $issue, string $version = '', string $type = 'error' ): void {
		if ( self::$notice_registered ) {
			return;
		}

		self::$pending_notice = array(
			'issue'   => $issue,
			'version' => $version,
			'type'    => $type,
		);

		self::$notice_registered = true;

		add_action( 'admin_notices', array( self::class, 'renderDependencyNotice' ) );
	}

	/**
	 * Render the queued dependency notice inside admin_notices.
	 *
	 * Builds translated text inside the action callback when text domains are fully ready.
	 *
	 * @return void
	 */
	public static function renderDependencyNotice(): void {
		if ( empty( self::$pending_notice ) ) {
			return;
		}

		$notice      = self::$pending_notice;
		$plugin_name = defined( 'PINVORA_PLUGIN_NAME' ) ? PINVORA_PLUGIN_NAME : 'Pinvora – Delivery Checker for WooCommerce';
		$message     = '';

		switch ( $notice['issue'] ) {
			case 'php':
				$message = sprintf(
					/* translators: 1: Plugin name, 2: Required PHP version */
					__( '%1$s requires at least PHP version %2$s.', 'pinvora-delivery-checker-for-woocommerce' ),
					$plugin_name,
					$notice['version']
				);
				break;

			case 'wp':
				$message = sprintf(
					/* translators: 1: Plugin name, 2: Required WordPress version */
					__( '%1$s requires at least WordPress version %2$s.', 'pinvora-delivery-checker-for-woocommerce' ),
					$plugin_name,
					$notice['version']
				);
				break;

			case 'wc_missing':
				$message = sprintf(
					/* translators: %s: Plugin name */
					__( '%s requires WooCommerce to be installed and active.', 'pinvora-delivery-checker-for-woocommerce' ),
					$plugin_name
				);
				break;

			case 'wc_version':
				$message = sprintf(
					/* translators: 1: Plugin name, 2: Required WooCommerce version */
					__( '%1$s requires at least WooCommerce version %2$s.', 'pinvora-delivery-checker-for-woocommerce' ),
					$plugin_name,
					$notice['version']
				);
				break;
		}

		if ( ! empty( $message ) ) {
			$type  = in_array( $notice['type'], array( 'error', 'warning', 'info', 'success' ), true ) ? $notice['type'] : 'error';
			$class = sprintf( 'notice notice-%s is-dismissible', esc_attr( $type ) );

			printf(
				'<div class="%1$s"><p><strong>%2$s:</strong> %3$s</p></div>',
				esc_attr( $class ),
				esc_html( $plugin_name ),
				esc_html( $message )
			);
		}
	}

	/**
	 * Check if PHP version meets requirement.
	 *
	 * @return bool
	 */
	public static function isPHPCompatible() {
		$php_version = defined( 'PINVORA_REQUIRED_PHP_VERSION' ) ? PINVORA_REQUIRED_PHP_VERSION : '7.4.0';
		return version_compare( PHP_VERSION, $php_version, '>=' );
	}

	/**
	 * Check if WordPress version meets requirement.
	 *
	 * @return bool
	 */
	public static function isWordPressCompatible() {
		$wp_version = defined( 'PINVORA_REQUIRED_WP_VERSION' ) ? PINVORA_REQUIRED_WP_VERSION : '6.0.0';
		return version_compare( get_bloginfo( 'version' ), $wp_version, '>=' );
	}

	/**
	 * Check if WooCommerce is installed and active.
	 *
	 * @return bool
	 */
	public static function isWooCommerceActive() {
		return class_exists( 'WooCommerce' ) || self::isActive( 'woocommerce/woocommerce.php' );
	}

	/**
	 * Check if WooCommerce version meets requirement.
	 *
	 * @return bool
	 */
	public static function isWooCompatible() {
		$wc_version  = defined( 'PINVORA_WC_REQUIRED_VERSION' ) ? PINVORA_WC_REQUIRED_VERSION : '7.1.0';
		$woo_version = self::getWooVersion();
		return version_compare( $woo_version, $wc_version, '>=' );
	}

	/**
	 * Get WooCommerce version.
	 *
	 * @return string
	 */
	public static function getWooVersion() {
		if ( defined( 'WC_VERSION' ) ) {
			return WC_VERSION;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins( '/woocommerce' );
		return $plugins['woocommerce.php']['Version'] ?? '1.0.0';
	}

	/**
	 * Check if a specific plugin is active.
	 *
	 * @param string $plugin_path Relative path to plugin main file.
	 * @return bool
	 */
	public static function isActive( $plugin_path ) {
		$active_plugins = apply_filters( 'pinvora_active_plugins', get_option( 'active_plugins', array() ) );

		if ( is_multisite() ) {
			$active_plugins = array_merge( $active_plugins, get_site_option( 'active_sitewide_plugins', array() ) );
		}

		return in_array( $plugin_path, $active_plugins, true ) || array_key_exists( $plugin_path, $active_plugins );
	}

	/**
	 * Display an admin notice safely.
	 *
	 * @param string $message Notice content.
	 * @param string $type Notice type ('error', 'warning', 'info', 'success').
	 * @return void
	 */
	public static function adminNotice( $message, $type = 'error' ) {
		add_action(
			'admin_notices',
			function () use ( $message, $type ) {
				$class       = sprintf( 'notice notice-%s is-dismissible', esc_attr( $type ) );
				$plugin_name = defined( 'PINVORA_PLUGIN_NAME' ) ? PINVORA_PLUGIN_NAME : 'Pinvora';
				printf(
					'<div class="%1$s"><p><strong>%2$s:</strong> %3$s</p></div>',
					esc_attr( $class ),
					esc_html( $plugin_name ),
					esc_html( $message )
				);
			}
		);
	}
}
