<?php

namespace Pinvora\App\Controllers\Store;

defined( 'ABSPATH' ) || exit;

use Pinvora\App\Helpers\Constants;
use Pinvora\App\Controllers\Controller;
use Pinvora\App\Helpers\Common;
use Pinvora\App\Helpers\Session;
use Pinvora\App\Helpers\Util;
use Pinvora\App\Models\SettingsModel;

class CheckerController implements Controller {
	/**
	 * Track rendered product IDs in the current request to prevent duplicate output.
	 *
	 * @var array<int, bool>
	 */
	private static $rendered_products = [];

	/**
	 * Register storefront hooks and shortcode.
	 *
	 * @return void
	 */
	public static function register() {
		// Enqueue scripts and styles
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueueStoreAssets' ] );

		// Register delivery checker shortcode [pinvora_checker]
		add_shortcode( 'pinvora_checker', [ self::class, 'renderShortcode' ] );

		// Register single product hook on 'init' so options and filters run after WordPress initializes.
		add_action( 'init', [ self::class, 'registerProductHook' ] );
	}

	/**
	 * Register the product page checker hook based on the configured widget position setting.
	 *
	 * Hooked to 'init' so database settings and translations are loaded at the correct lifecycle stage.
	 *
	 * @return void
	 */
	public static function registerProductHook(): void {
		$position = SettingsModel::getSetting( 'widget_position', 'woocommerce_after_add_to_cart_button' );
		if ( 'shortcode_only' !== $position && ! empty( $position ) ) {
			$priority = 20;
			if ( 'woocommerce_before_add_to_cart_form' === $position ) {
				$priority = 5;
			} elseif ( 'woocommerce_after_add_to_cart_form' === $position ) {
				$priority = 15;
			}
			add_action( $position, [ self::class, 'renderProductChecker' ], $priority );
		}
	}

	/**
	 * Enqueue storefront styles and scripts when on product pages or pages with the shortcode.
	 *
	 * @return void
	 */
	public static function enqueueStoreAssets() {
		if ( ! SettingsModel::isDeliveryCheckerEnabled() ) {
			return;
		}

		$should_enqueue = false;

		if ( function_exists( 'is_product' ) && is_product() ) {
			$should_enqueue = true;
		}

		global $post;
		if ( ! $should_enqueue && is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'pinvora_checker' ) ) {
			$should_enqueue = true;
		}

		$should_enqueue = apply_filters( 'pinvora_should_enqueue_store_assets', $should_enqueue );

		if ( ! $should_enqueue ) {
			return;
		}

		$plugin_url = PINVORA_PLUGIN_URL;
		$version    = defined( 'PINVORA_VERSION' ) ? PINVORA_VERSION : '1.0.0';

		wp_enqueue_style(
			'pinvora-store-css',
			$plugin_url . 'assets/store/css/checker.css',
			[],
			$version
		);

		wp_enqueue_script(
			'pinvora-store-js',
			$plugin_url . 'assets/store/js/checker.js',
			[ 'jquery' ],
			$version,
			true
		);

		$store_data = [
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => Common::createNonce(),
			'savedPincode' => Session::getSessionPinCode(),
			'i18n'         => [
				'checking'     => __( 'Checking delivery...', 'pinvora-delivery-checker-for-woocommerce' ),
				'emptyPincode' => __( 'Please enter a PIN code.', 'pinvora-delivery-checker-for-woocommerce' ),
				'error'        => __( 'Unable to check delivery. Please try again.', 'pinvora-delivery-checker-for-woocommerce' ),
			],
		];

		wp_localize_script(
			'pinvora-store-js',
			'pinvoraStoreData',
			$store_data
		);
	}

	/**
	 * Render the checker widget on the WooCommerce single product page.
	 *
	 * @return void
	 */
	public static function renderProductChecker() {
		if ( ! SettingsModel::isDeliveryCheckerEnabled() ) {
			return;
		}

		// Only render on single product page
		if ( function_exists( 'is_product' ) && ! is_product() && ! is_singular( 'product' ) ) {
			return;
		}

		global $product;
		$product_id = 0;

		if ( is_a( $product, 'WC_Product' ) ) {
			$product_id = $product->get_id();
		} elseif ( function_exists( 'get_the_ID' ) ) {
			$product_id = (int) get_the_ID();
		}

		if ( empty( $product_id ) ) {
			return;
		}

		// Prevent duplicate output on the same product page (e.g. from multiple hook calls, sticky bars, variations)
		if ( isset( self::$rendered_products[ $product_id ] ) ) {
			return;
		}

		// Check if product description already contains the manual shortcode
		$post = get_post( $product_id );
		if ( $post && has_shortcode( $post->post_content, 'pinvora_checker' ) ) {
			return;
		}

		self::$rendered_products[ $product_id ] = true;
		self::renderWidget( $product_id, true );
	}

	/**
	 * Render the delivery checker shortcode [pinvora_checker].
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered HTML.
	 */
	public static function renderShortcode( $atts ) {
		if ( ! SettingsModel::isDeliveryCheckerEnabled() ) {
			return '';
		}

		$atts = shortcode_atts(
			[
				'product_id' => 0,
			],
			$atts,
			'pinvora_checker'
		);

		$product_id = absint( $atts['product_id'] );
		if ( 0 === $product_id && function_exists( 'get_the_ID' ) ) {
			$product_id = (int) get_the_ID();
		}

		if ( ! empty( $product_id ) ) {
			self::$rendered_products[ $product_id ] = true;
		}

		return self::renderWidget( $product_id, false );
	}

	/**
	 * Output or return the rendered widget template using WooCommerce wc_get_template().
	 *
	 * Allows theme developers to override this template by placing a copy at:
	 *   yourtheme/pinvora/checker-widget.php
	 *
	 * @param int  $product_id Product ID.
	 * @param bool $display Whether to print or return.
	 * @return string|void
	 */
	public static function renderWidget( int $product_id = 0, bool $display = true ) {
		if ( ! SettingsModel::isDeliveryCheckerEnabled() ) {
			return $display ? null : '';
		}

		$settings    = SettingsModel::getSettings();
		$plugin_path = PINVORA_PLUGIN_PATH;

		$widget_title       = $settings['widget_title'] ?? 'Delivery & COD Availability';
		$widget_button_text = $settings['widget_button_text'] ?? 'Check';
		$widget_placeholder = $settings['widget_placeholder'] ?? 'Enter PIN code';

		if ( 'Delivery & COD Availability' === $widget_title ) {
			$widget_title = __( 'Delivery & COD Availability', 'pinvora-delivery-checker-for-woocommerce' );
		}
		if ( 'Check' === $widget_button_text ) {
			$widget_button_text = __( 'Check', 'pinvora-delivery-checker-for-woocommerce' );
		}
		if ( 'Enter PIN code' === $widget_placeholder ) {
			$widget_placeholder = __( 'Enter PIN code', 'pinvora-delivery-checker-for-woocommerce' );
		}

		$data = [
			'product_id'         => $product_id,
			'widget_title'       => $widget_title,
			'widget_button_text' => $widget_button_text,
			'widget_placeholder' => $widget_placeholder,
			'saved_pincode'      => Session::getSessionPinCode(),
		];

		if ( ! $display ) {
			ob_start();
		}

		if ( function_exists( 'wc_get_template' ) ) {
			wc_get_template(
				'checker-widget.php',
				$data,
				'pinvora/',
				$plugin_path . 'App/Views/Store/'
			);
		} else {
			$template_path = $plugin_path . 'App/Views/Store/checker-widget.php';
			Util::renderTemplate( $template_path, $data, true );
		}

		if ( ! $display ) {
			return ob_get_clean();
		}
	}
}
