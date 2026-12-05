<?php

namespace Pinvora\App\Controllers;

defined( 'ABSPATH' ) || exit;

interface Controller {
	/**
	 * Register hooks, filters, and routes for this controller.
	 *
	 * @return void
	 */
	public static function register();
}
