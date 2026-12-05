<?php

namespace Pinvora\App\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use Pinvora\App\Controllers\Controller;
use Pinvora\App\Helpers\Common;
use Pinvora\App\Helpers\Input;
use Pinvora\App\Models\SettingsModel;

class SettingsAdminController implements Controller {
	/**
	 * Register controller hooks.
	 *
	 * @return void
	 */
	public static function register() {
		// Registered through AjaxDispatcher
	}

	/**
	 * AJAX endpoint: Retrieve current Pinvora plugin settings.
	 *
	 * @return void
	 */
	public static function getSettings() {
		if ( ! Common::hasAdminPrivilege() ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'pinvora-delivery-checker-for-woocommerce' ) ], 403 );
		}

		$settings = SettingsModel::getSettings( true );
		wp_send_json_success( $settings );
	}

	/**
	 * AJAX endpoint: Save updated Pinvora plugin settings.
	 *
	 * Note: Nonce and administrator capability verification are performed centrally
	 * in AjaxDispatcher::handleAdminRequest before this handler is invoked.
	 *
	 * @return void
	 */
	public static function saveSettings() {
		if ( ! Common::hasAdminPrivilege() ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'pinvora-delivery-checker-for-woocommerce' ) ], 403 );
		}

		$raw_input = Input::get( 'settings', null, 'post' );
		if ( null === $raw_input ) {
			$raw_input = Input::get( 'settings', null, 'params' );
		}

		$raw_settings = null;
		if ( is_string( $raw_input ) ) {
			// Input::get() has already unslashed and sanitized this value.
			$decoded = json_decode( $raw_input, true );
			if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
				$raw_settings = $decoded;
			}
		} elseif ( is_array( $raw_input ) ) {
			$raw_settings = $raw_input;
		}

		if ( ! is_array( $raw_settings ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid settings payload.', 'pinvora-delivery-checker-for-woocommerce' ),
				],
				400
			);
		}

		$validation = SettingsModel::validateSettings( $raw_settings );
		if ( is_wp_error( $validation ) ) {
			wp_send_json_error(
				[
					'message' => $validation->get_error_message(),
					'code'    => $validation->get_error_code(),
				],
				400
			);
		}

		$updated = SettingsModel::updateSettings( $raw_settings );

		wp_send_json_success( [
			'message'  => __( 'Settings saved successfully.', 'pinvora-delivery-checker-for-woocommerce' ),
			'settings' => $updated,
		] );
	}
}
