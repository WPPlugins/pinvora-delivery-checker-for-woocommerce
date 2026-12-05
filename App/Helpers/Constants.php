<?php

namespace Pinvora\App\Helpers;

defined( 'ABSPATH' ) || exit;

class Constants {
	/** Option key storing general plugin settings */
	const OPTION_SETTINGS = 'pinvora_settings';

	/** Option key storing current database schema version */
	const OPTION_DB_VERSION = 'pinvora_db_version';

	/** Custom table name for PIN codes (without wpdb prefix) */
	const TABLE_PINCODES = 'pinvora_pincodes';

	/** Security nonce action for AJAX requests */
	const NONCE_ACTION = 'pinvora_security_nonce';

	/** Nonce request parameter name */
	const NONCE_KEY = 'security';

	/** Transient prefix for cached PIN lookups */
	const TRANSIENT_PREFIX = 'pinvora_pin_';

	/** WooCommerce Order metadata keys */
	const ORDER_META_DELIVERY_DATE = '_pinvora_delivery_date';
	const ORDER_META_PINCODE       = '_pinvora_pincode';
	const ORDER_META_COD_STATUS    = '_pinvora_cod_available';

	/** User session / cookie key for remembered PIN code */
	const SESSION_PINCODE_KEY = 'pinvora_user_pincode';
}
