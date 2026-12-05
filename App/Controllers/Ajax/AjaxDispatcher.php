<?php

namespace Pinvora\App\Controllers\Ajax;

defined( 'ABSPATH' ) || exit;

use Pinvora\App\Helpers\Constants;
use Pinvora\App\Controllers\Admin\PinCodeAdminController;
use Pinvora\App\Controllers\Admin\SettingsAdminController;
use Pinvora\App\Controllers\Controller;
use Pinvora\App\Helpers\Common;
use Pinvora\App\Helpers\Input;
use Pinvora\App\Helpers\Session;
use Pinvora\App\Models\DeliveryCalculator;

class AjaxDispatcher implements Controller {
	/**
	 * Register AJAX endpoints for authenticated and unauthenticated requests.
	 *
	 * @return void
	 */
	public static function register() {
		// Admin authenticated AJAX
		add_action( 'wp_ajax_pinvora_admin_action', [ self::class, 'handleAdminRequest' ] );

		// Public storefront delivery check AJAX
		add_action( 'wp_ajax_pinvora_check_pincode', [ self::class, 'handlePublicCheck' ] );
		add_action( 'wp_ajax_nopriv_pinvora_check_pincode', [ self::class, 'handlePublicCheck' ] );
	}

	/**
	 * Handle admin authenticated AJAX calls with strict nonce and capability validation.
	 *
	 * @return void
	 */
	public static function handleAdminRequest() {
		try {
			if ( ! Common::hasAdminPrivilege() ) {
				wp_send_json_error( [
					'message' => __( 'Insufficient permissions.', 'pinvora-delivery-checker-for-woocommerce' ),
				], 403 );
			}

			$nonce = Input::get( Constants::NONCE_KEY, '', 'params', 'key' );
			if ( ! Common::verifyNonce( $nonce ) ) {
				wp_send_json_error( [
					'message' => __( 'Security verification failed. Please refresh the page.', 'pinvora-delivery-checker-for-woocommerce' ),
				], 403 );
			}

			$method   = Input::get( 'method', '', 'params', 'key' );
			$handlers = self::getAdminHandlers();

			if ( ! isset( $handlers[ $method ] ) || ! is_callable( $handlers[ $method ] ) ) {
				wp_send_json_error( [
					'message' => __( 'Invalid or unknown admin method requested.', 'pinvora-delivery-checker-for-woocommerce' ),
				], 400 );
			}

			call_user_func( $handlers[ $method ] );
		} catch ( \Exception $e ) {
			wp_send_json_error( [
				'message' => __( 'An unexpected server error occurred.', 'pinvora-delivery-checker-for-woocommerce' ),
			], 500 );
		}
	}

	/**
	 * Handle public storefront PIN check AJAX calls.
	 *
	 * @return void
	 */
	public static function handlePublicCheck() {
		try {
			$nonce = Input::get( Constants::NONCE_KEY, '', 'params', 'key' );
			if ( ! Common::verifyNonce( $nonce ) ) {
				wp_send_json_error( [
					'message' => __( 'Security check failed. Please reload the page.', 'pinvora-delivery-checker-for-woocommerce' ),
				], 403 );
			}

			$pin_code   = Input::get( 'pincode', '', 'params', 'text' );
			$product_id = Input::get( 'product_id', 0, 'params', 'int' );

			if ( empty( $pin_code ) ) {
				wp_send_json_error( [
					'message' => __( 'Please enter a valid PIN code.', 'pinvora-delivery-checker-for-woocommerce' ),
				], 400 );
			}

			$response = DeliveryCalculator::calculateDelivery( $pin_code, $product_id );

			// Remember valid PIN code in customer session
			if ( ! empty( $response['is_serviceable'] ) ) {
				Session::setSessionPinCode( $pin_code );
			}

			wp_send_json_success( $response );
		} catch ( \Exception $e ) {
			wp_send_json_error( [
				'message' => __( 'Unable to check delivery at this moment.', 'pinvora-delivery-checker-for-woocommerce' ),
			], 500 );
		}
	}

	/**
	 * Map admin method names to their respective handler callables.
	 *
	 * @return array
	 */
	public static function getAdminHandlers() {
		$handlers = [
			'get_pincodes'      => [ PinCodeAdminController::class, 'getPincodes' ],
			'get_pincode'       => [ PinCodeAdminController::class, 'getPincode' ],
			'save_pincode'      => [ PinCodeAdminController::class, 'savePincode' ],
			'delete_pincode'    => [ PinCodeAdminController::class, 'deletePincode' ],
			'toggle_status'     => [ PinCodeAdminController::class, 'toggleStatus' ],
			'toggle_cod_status' => [ PinCodeAdminController::class, 'toggleCodStatus' ],
			'get_settings'      => [ SettingsAdminController::class, 'getSettings' ],
			'save_settings'     => [ SettingsAdminController::class, 'saveSettings' ],
		];

		return apply_filters( 'pinvora_admin_ajax_handlers', $handlers );
	}
}
