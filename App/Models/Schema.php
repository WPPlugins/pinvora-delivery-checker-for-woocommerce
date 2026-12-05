<?php

namespace Pinvora\App\Models;

defined( 'ABSPATH' ) || exit;

use Pinvora\App\Helpers\Constants;

class Schema {
	/**
	 * Create or upgrade custom database tables using dbDelta.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		$table_name      = $wpdb->prefix . Constants::TABLE_PINCODES;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pincode varchar(20) NOT NULL,
			city varchar(100) DEFAULT '',
			state varchar(100) DEFAULT '',
			status tinyint(1) NOT NULL DEFAULT 1,
			cod_status tinyint(1) NOT NULL DEFAULT 1,
			delivery_duration_min smallint(5) unsigned NOT NULL DEFAULT 0,
			delivery_duration_max smallint(5) unsigned NOT NULL DEFAULT 0,
			processing_days smallint(5) unsigned NOT NULL DEFAULT 0,
			rule_id bigint(20) unsigned DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY idx_pincode (pincode),
			KEY idx_status (status),
			KEY idx_cod_status (cod_status),
			KEY idx_rule_id (rule_id)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		ob_start();
		dbDelta( $sql );
		ob_end_clean();

		$version = defined( 'PINVORA_VERSION' ) ? PINVORA_VERSION : '1.0.0';
		update_option( Constants::OPTION_DB_VERSION, $version );
	}
}
