<?php

namespace Pinvora\App\Helpers;

defined( 'ABSPATH' ) || exit;

class Common {
	/**
	 * Check if current user has administrative permissions.
	 *
	 * @param string $capability Capability to check.
	 * @return bool
	 */
	public static function hasAdminPrivilege( $capability = 'manage_woocommerce' ) {
		$capability = apply_filters( 'pinvora_admin_capability', $capability );

		if ( current_user_can( $capability ) || current_user_can( 'manage_options' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Generate a security nonce.
	 *
	 * @param string $action Nonce action name.
	 * @return string
	 */
	public static function createNonce( $action = '' ) {
		if ( empty( $action ) ) {
			$action = Constants::NONCE_ACTION;
		}

		return wp_create_nonce( $action );
	}

	/**
	 * Verify a security nonce.
	 *
	 * @param string $nonce Nonce token to verify.
	 * @param string $action Action name.
	 * @return bool
	 */
	public static function verifyNonce( string $nonce, string $action = '' ): bool {
		if ( empty( $nonce ) ) {
			return false;
		}

		if ( empty( $action ) ) {
			$action = Constants::NONCE_ACTION;
		}

		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Check whether WooCommerce HPOS (High-Performance Order Storage) is enabled.
	 *
	 * @return bool
	 */
	public static function isHposEnabled() {
		return function_exists( 'wc_get_container' ) &&
			class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) &&
			wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled();
	}
}
