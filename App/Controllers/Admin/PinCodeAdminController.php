<?php

namespace Pinvora\App\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use Pinvora\App\Controllers\Controller;
use Pinvora\App\Helpers\Common;
use Pinvora\App\Helpers\Input;
use Pinvora\App\Models\PinCodeModel;

class PinCodeAdminController implements Controller {
	/**
	 * Register controller hooks.
	 *
	 * @return void
	 */
	public static function register() {
		// Registered through AjaxDispatcher
	}

	/**
	 * AJAX endpoint: Retrieve paginated PIN codes list.
	 *
	 * @return void
	 */
	public static function getPincodes() {
		if ( ! Common::hasAdminPrivilege() ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'pinvora-delivery-checker-for-woocommerce' ) ], 403 );
		}

		$order_dir = strtoupper( trim( Input::get( 'order', 'DESC', 'params', 'key' ) ) );
		$args      = [
			'page'       => Input::get( 'page', 1, 'params', 'int' ),
			'per_page'   => Input::get( 'per_page', 20, 'params', 'int' ),
			'search'     => Input::get( 'search', '', 'params', 'text' ),
			'status'     => Input::get( 'status', 'all', 'params', 'text' ),
			'cod_status' => Input::get( 'cod_status', 'all', 'params', 'text' ),
			'order_by'   => Input::get( 'order_by', 'id', 'params', 'key' ),
			'order'      => 'ASC' === $order_dir ? 'ASC' : 'DESC',
		];

		$result = PinCodeModel::getPinCodesList( $args );
		wp_send_json_success( $result );
	}

	/**
	 * AJAX endpoint: Retrieve a single PIN code record by ID.
	 *
	 * @return void
	 */
	public static function getPincode() {
		if ( ! Common::hasAdminPrivilege() ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'pinvora-delivery-checker-for-woocommerce' ) ], 403 );
		}

		$id = Input::get( 'id', 0, 'params', 'int' );
		if ( $id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Invalid PIN code ID specified.', 'pinvora-delivery-checker-for-woocommerce' ) ], 400 );
		}

		$record = PinCodeModel::getPinCode( $id );
		if ( ! $record ) {
			wp_send_json_error( [ 'message' => __( 'PIN code not found.', 'pinvora-delivery-checker-for-woocommerce' ) ], 404 );
		}

		// Ensure strictly typed integer values
		$record['id']                    = (int) $record['id'];
		$record['status']                = (int) $record['status'];
		$record['cod_status']            = (int) $record['cod_status'];
		$record['delivery_duration_min'] = (int) $record['delivery_duration_min'];
		$record['delivery_duration_max'] = (int) $record['delivery_duration_max'];
		$record['processing_days']       = (int) $record['processing_days'];

		wp_send_json_success( $record );
	}

	/**
	 * AJAX endpoint: Create or update a PIN code record.
	 *
	 * Note: Nonce and administrator capability verification are performed centrally
	 * in AjaxDispatcher::handleAdminRequest before this handler is invoked.
	 *
	 * @return void
	 */
	public static function savePincode() {
		if ( ! Common::hasAdminPrivilege() ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'pinvora-delivery-checker-for-woocommerce' ) ], 403 );
		}

		$id       = Input::get( 'id', 0, 'params', 'int' );
		$pin_data = [
			'pincode'               => Input::get( 'pincode', '', 'params', 'text' ),
			'city'                  => Input::get( 'city', '', 'params', 'text' ),
			'state'                 => Input::get( 'state', '', 'params', 'text' ),
			'status'                => Input::get( 'status', 1, 'params', 'int' ) ? 1 : 0,
			'cod_status'            => Input::get( 'cod_status', 1, 'params', 'int' ) ? 1 : 0,
			'delivery_duration_min' => min( 60, max( 0, Input::get( 'delivery_duration_min', 0, 'params', 'int' ) ) ),
			'delivery_duration_max' => min( 60, max( 0, Input::get( 'delivery_duration_max', 0, 'params', 'int' ) ) ),
			'processing_days'       => min( 30, max( 0, Input::get( 'processing_days', 0, 'params', 'int' ) ) ),
		];

		if ( $id > 0 ) {
			$result = PinCodeModel::updatePinCode( $id, $pin_data );
		} else {
			$result = PinCodeModel::createPinCode( $pin_data );
		}

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result, 400 );
		}
	}

	/**
	 * AJAX endpoint: Delete a PIN code record.
	 *
	 * @return void
	 */
	public static function deletePincode() {
		if ( ! Common::hasAdminPrivilege() ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'pinvora-delivery-checker-for-woocommerce' ) ], 403 );
		}

		$id = Input::get( 'id', 0, 'params', 'int' );
		if ( $id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Invalid PIN code ID specified.', 'pinvora-delivery-checker-for-woocommerce' ) ], 400 );
		}

		$result = PinCodeModel::deletePinCode( $id );
		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result, 400 );
		}
	}

	/**
	 * AJAX endpoint: Toggle serviceability status.
	 *
	 * @return void
	 */
	public static function toggleStatus() {
		if ( ! Common::hasAdminPrivilege() ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'pinvora-delivery-checker-for-woocommerce' ) ], 403 );
		}

		$id     = Input::get( 'id', 0, 'params', 'int' );
		$status = Input::get( 'status', 0, 'params', 'int' );

		if ( $id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Invalid ID specified.', 'pinvora-delivery-checker-for-woocommerce' ) ], 400 );
		}

		$success = PinCodeModel::toggleStatus( $id, $status );
		if ( $success ) {
			wp_send_json_success( [
				'message' => __( 'Status updated successfully.', 'pinvora-delivery-checker-for-woocommerce' ),
				'status'  => $status,
			] );
		} else {
			wp_send_json_error( [ 'message' => __( 'Failed to update status.', 'pinvora-delivery-checker-for-woocommerce' ) ], 400 );
		}
	}

	/**
	 * AJAX endpoint: Toggle COD availability status.
	 *
	 * @return void
	 */
	public static function toggleCodStatus() {
		if ( ! Common::hasAdminPrivilege() ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'pinvora-delivery-checker-for-woocommerce' ) ], 403 );
		}

		$id         = Input::get( 'id', 0, 'params', 'int' );
		$cod_status = Input::get( 'cod_status', 0, 'params', 'int' );

		if ( $id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Invalid ID specified.', 'pinvora-delivery-checker-for-woocommerce' ) ], 400 );
		}

		$success = PinCodeModel::toggleCodStatus( $id, $cod_status );
		if ( $success ) {
			wp_send_json_success( [
				'message'    => __( 'COD availability updated successfully.', 'pinvora-delivery-checker-for-woocommerce' ),
				'cod_status' => $cod_status,
			] );
		} else {
			wp_send_json_error( [ 'message' => __( 'Failed to update COD status.', 'pinvora-delivery-checker-for-woocommerce' ) ], 400 );
		}
	}
}
