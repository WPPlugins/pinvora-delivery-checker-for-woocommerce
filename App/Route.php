<?php

namespace Pinvora\App;

defined( 'ABSPATH' ) || exit;

use Pinvora\App\Controllers\Admin\AdminController;
use Pinvora\App\Controllers\Ajax\AjaxDispatcher;
use Pinvora\App\Controllers\Store\CheckerController;
use Pinvora\App\Helpers\Constants;
use Pinvora\App\Models\Schema;

class Route {

	/**
	 * Bootstrap controllers and hooks.
	 */
	public static function init(): void {
		self::maybe_upgrade_db();

		do_action( 'pinvora_before_init' );

		if ( is_admin() ) {
			AdminController::register();
		}

		AjaxDispatcher::register();
		CheckerController::register();

		do_action( 'pinvora_after_init' );
	}

	/**
	 * Run schema migrations when the database version is missing or lower than PINVORA_VERSION.
	 *
	 * Performs a single version comparison without executing per-request table discovery queries.
	 */
	private static function maybe_upgrade_db(): void {
		$db_version      = get_option( Constants::OPTION_DB_VERSION, false );
		$current_version = defined( 'PINVORA_VERSION' ) ? PINVORA_VERSION : '1.0.0';

		if ( false === $db_version || version_compare( (string) $db_version, $current_version, '<' ) ) {
			Schema::install();
			update_option( Constants::OPTION_DB_VERSION, $current_version );
		}
	}
}
