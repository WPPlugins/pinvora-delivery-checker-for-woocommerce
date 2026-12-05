<?php

namespace Pinvora\App\Models;

defined( 'ABSPATH' ) || exit;

use Pinvora\App\Helpers\Constants;

class PinCodeModel {
	/**
	 * Get the full custom table name including WordPress prefix.
	 *
	 * @return string
	 */
	public static function getTableName() {
		global $wpdb;
		$primary = $wpdb->prefix . Constants::TABLE_PINCODES;
		return $primary;
	}

	/**
	 * Create a new PIN code record in the database.
	 *
	 * @param array $data Raw input data.
	 * @return array Result array with status, message, and ID on success.
	 */
	public static function createPinCode( array $data ) {
		global $wpdb;

		$raw_pincode = isset( $data['pincode'] ) ? (string) $data['pincode'] : '';
		if ( wp_strip_all_tags( $raw_pincode ) !== $raw_pincode ) {
			return [
				'success' => false,
				'message' => __( 'Invalid PIN code format. Must contain 3 to 10 alphanumeric characters.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		$pin_code = sanitize_text_field( trim( $raw_pincode ) );
		if ( empty( $pin_code ) ) {
			return [
				'success' => false,
				'message' => __( 'PIN code cannot be empty.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		// Normalize PIN code by removing multiple inner spaces
		$pin_code = preg_replace( '/\s+/', ' ', $pin_code );

		// Strict PIN code format: 3 to 10 alphanumeric characters, hyphens, or single spaces
		if ( strlen( $pin_code ) < 3 || strlen( $pin_code ) > 10 || ! preg_match( '/^[a-zA-Z0-9\s\-]{3,10}$/', $pin_code ) ) {
			return [
				'success' => false,
				'message' => __( 'Invalid PIN code format. Must contain 3 to 10 alphanumeric characters.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		// Check for duplicate PIN code
		$table = esc_sql( self::getTableName() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Check existing by safe table name and prepared PIN code.
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE pincode = %s LIMIT 1", $pin_code ) );

		if ( $existing ) {
			return [
				'success' => false,
				'message' => sprintf(
					/* translators: %s: PIN code */
					__( 'PIN code "%s" already exists in the database.', 'pinvora-delivery-checker-for-woocommerce' ),
					esc_html( $pin_code )
				),
			];
		}

		$city                  = isset( $data['city'] ) ? mb_substr( sanitize_text_field( trim( $data['city'] ) ), 0, 100 ) : '';
		$state                 = isset( $data['state'] ) ? mb_substr( sanitize_text_field( trim( $data['state'] ) ), 0, 100 ) : '';
		$status                = ! isset( $data['status'] ) || ! empty( $data['status'] ) ? 1 : 0;
		$cod_status            = ! isset( $data['cod_status'] ) || ! empty( $data['cod_status'] ) ? 1 : 0;
		$delivery_duration_min = isset( $data['delivery_duration_min'] ) ? min( 60, absint( $data['delivery_duration_min'] ) ) : 0;
		$delivery_duration_max = isset( $data['delivery_duration_max'] ) ? min( 60, absint( $data['delivery_duration_max'] ) ) : 0;
		$processing_days       = isset( $data['processing_days'] ) ? min( 30, absint( $data['processing_days'] ) ) : 0;

		// Ensure max duration is at least min duration if min is specified
		if ( $delivery_duration_min > 0 && $delivery_duration_max > 0 && $delivery_duration_max < $delivery_duration_min ) {
			$delivery_duration_max = $delivery_duration_min;
		}

		$now = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into custom plugin table.
		$inserted = $wpdb->insert(
			$table,
			[
				'pincode'               => $pin_code,
				'city'                  => $city,
				'state'                 => $state,
				'status'                => $status,
				'cod_status'            => $cod_status,
				'delivery_duration_min' => $delivery_duration_min,
				'delivery_duration_max' => $delivery_duration_max,
				'processing_days'       => $processing_days,
				'created_at'            => $now,
				'updated_at'            => $now,
			],
			[ '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s' ]
		);

		if ( false === $inserted ) {
			return [
				'success' => false,
				'message' => __( 'Database error: Could not insert PIN code.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		$insert_id = (int) $wpdb->insert_id;
		self::deleteCache( $pin_code, $insert_id );

		return [
			'success' => true,
			'id'      => $insert_id,
			'item'    => self::getPinCode( $insert_id ),
			'message' => __( 'PIN code created successfully.', 'pinvora-delivery-checker-for-woocommerce' ),
		];
	}

	/**
	 * Update an existing PIN code record.
	 *
	 * @param int   $id Record ID.
	 * @param array $data Updated fields.
	 * @return array Result array with status and message.
	 */
	public static function updatePinCode( int $id, array $data ) {
		global $wpdb;

		$table    = self::getTableName();
		$existing = self::getPinCode( $id );

		if ( ! $existing ) {
			return [
				'success' => false,
				'message' => __( 'Record not found.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		$update_fields  = [];
		$update_formats = [];

		if ( isset( $data['pincode'] ) ) {
			$raw_pincode = (string) $data['pincode'];
			if ( wp_strip_all_tags( $raw_pincode ) !== $raw_pincode ) {
				return [
					'success' => false,
					'message' => __( 'Invalid PIN code format. Must contain 3 to 10 alphanumeric characters.', 'pinvora-delivery-checker-for-woocommerce' ),
				];
			}

			$new_pincode = sanitize_text_field( trim( $raw_pincode ) );
			$new_pincode = preg_replace( '/\s+/', ' ', $new_pincode );

			if ( empty( $new_pincode ) ) {
				return [
					'success' => false,
					'message' => __( 'PIN code cannot be empty.', 'pinvora-delivery-checker-for-woocommerce' ),
				];
			}

			// Strict PIN code format: 3 to 10 alphanumeric characters, hyphens, or single spaces
			if ( strlen( $new_pincode ) < 3 || strlen( $new_pincode ) > 10 || ! preg_match( '/^[a-zA-Z0-9\s\-]{3,10}$/', $new_pincode ) ) {
				return [
					'success' => false,
					'message' => __( 'Invalid PIN code format. Must contain 3 to 10 alphanumeric characters.', 'pinvora-delivery-checker-for-woocommerce' ),
				];
			}

			// Check if new PIN code conflicts with another record
			$table = esc_sql( self::getTableName() );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Check duplicate by safe table name and prepared parameters.
			$conflict = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE pincode = %s AND id != %d LIMIT 1", $new_pincode, $id ) );

			if ( $conflict ) {
				return [
					'success' => false,
					'message' => sprintf(
						/* translators: %s: PIN code */
						__( 'PIN code "%s" already exists in the database.', 'pinvora-delivery-checker-for-woocommerce' ),
						esc_html( $new_pincode )
					),
				];
			}

			$update_fields['pincode'] = $new_pincode;
			$update_formats[]         = '%s';
			self::deleteCache( $existing['pincode'], $id );
		}

		if ( isset( $data['city'] ) ) {
			$update_fields['city'] = mb_substr( sanitize_text_field( trim( $data['city'] ) ), 0, 100 );
			$update_formats[]      = '%s';
		}

		if ( isset( $data['state'] ) ) {
			$update_fields['state'] = mb_substr( sanitize_text_field( trim( $data['state'] ) ), 0, 100 );
			$update_formats[]       = '%s';
		}

		if ( isset( $data['status'] ) ) {
			$update_fields['status'] = ! empty( $data['status'] ) ? 1 : 0;
			$update_formats[]        = '%d';
		}

		if ( isset( $data['cod_status'] ) ) {
			$update_fields['cod_status'] = ! empty( $data['cod_status'] ) ? 1 : 0;
			$update_formats[]            = '%d';
		}

		if ( isset( $data['delivery_duration_min'] ) ) {
			$update_fields['delivery_duration_min'] = min( 60, absint( $data['delivery_duration_min'] ) );
			$update_formats[]                       = '%d';
		}

		if ( isset( $data['delivery_duration_max'] ) ) {
			$update_fields['delivery_duration_max'] = min( 60, absint( $data['delivery_duration_max'] ) );
			$update_formats[]                       = '%d';
		}

		if ( isset( $data['processing_days'] ) ) {
			$update_fields['processing_days'] = min( 30, absint( $data['processing_days'] ) );
			$update_formats[]                 = '%d';
		}

		$effective_min = isset( $update_fields['delivery_duration_min'] ) ? $update_fields['delivery_duration_min'] : absint( $existing['delivery_duration_min'] );
		$effective_max = isset( $update_fields['delivery_duration_max'] ) ? $update_fields['delivery_duration_max'] : absint( $existing['delivery_duration_max'] );

		if ( $effective_min > 0 && $effective_max > 0 && $effective_max < $effective_min ) {
			$update_fields['delivery_duration_max'] = $effective_min;
			if ( ! isset( $data['delivery_duration_max'] ) ) {
				$update_formats[] = '%d';
			}
		}

		if ( empty( $update_fields ) ) {
			return [
				'success' => true,
				'id'      => $id,
				'item'    => $existing,
				'message' => __( 'No changes to update.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		$update_fields['updated_at'] = current_time( 'mysql' );
		$update_formats[]            = '%s';

		$table = esc_sql( self::getTableName() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Update custom plugin table.
		$updated = $wpdb->update(
			$table,
			$update_fields,
			[ 'id' => $id ],
			$update_formats,
			[ '%d' ]
		);

		if ( false === $updated ) {
			return [
				'success' => false,
				'message' => __( 'Database error: Could not update record.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		self::deleteCache( $existing['pincode'], $id );
		if ( ! empty( $update_fields['pincode'] ) && $update_fields['pincode'] !== $existing['pincode'] ) {
			self::deleteCache( $update_fields['pincode'], $id );
		}

		return [
			'success' => true,
			'id'      => $id,
			'item'    => self::getPinCode( $id ),
			'message' => __( 'PIN code updated successfully.', 'pinvora-delivery-checker-for-woocommerce' ),
		];
	}

	/**
	 * Delete a PIN code record.
	 *
	 * @param int $id Record ID.
	 * @return array Result array with status and message.
	 */
	public static function deletePinCode( int $id ) {
		global $wpdb;

		$table    = esc_sql( self::getTableName() );
		$existing = self::getPinCode( $id );

		if ( ! $existing ) {
			return [
				'success' => false,
				'message' => __( 'Record not found.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete from custom plugin table.
		$deleted = $wpdb->delete(
			$table,
			[ 'id' => $id ],
			[ '%d' ]
		);

		if ( false === $deleted ) {
			return [
				'success' => false,
				'message' => __( 'Database error: Could not delete record.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		self::deleteCache( $existing['pincode'], $id );

		return [
			'success' => true,
			'message' => __( 'PIN code deleted successfully.', 'pinvora-delivery-checker-for-woocommerce' ),
		];
	}

	/**
	 * Retrieve a single PIN code record by ID.
	 *
	 * @param int $id Record ID.
	 * @return array|null
	 */
	public static function getPinCode( int $id ) {
		global $wpdb;

		$cache_key = 'pincode_id_' . $id;
		$cached    = wp_cache_get( $cache_key, 'pinvora_pincodes' );
		if ( false !== $cached ) {
			return $cached;
		}

		$table = esc_sql( self::getTableName() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Lookup PIN code record by ID.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );

		$result = $row ?: null;
		wp_cache_set( $cache_key, $result, 'pinvora_pincodes', HOUR_IN_SECONDS );

		return $result;
	}

	/**
	 * Retrieve a single PIN code record by PIN code string.
	 *
	 * @param string $pin_code PIN code.
	 * @return array|null
	 */
	public static function getPinCodeByCode( string $pin_code ) {
		global $wpdb;

		$clean_pin = sanitize_text_field( trim( $pin_code ) );
		$clean_pin = preg_replace( '/\s+/', ' ', $clean_pin );
		if ( empty( $clean_pin ) ) {
			return null;
		}

		$cache_key = 'pincode_' . sanitize_key( $clean_pin );
		$cached    = wp_cache_get( $cache_key, 'pinvora_pincodes' );
		if ( false !== $cached ) {
			return $cached;
		}

		$table = esc_sql( self::getTableName() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Lookup PIN code record by unique PIN code.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE pincode = %s LIMIT 1", $clean_pin ), ARRAY_A );

		$result = $row ?: null;
		wp_cache_set( $cache_key, $result, 'pinvora_pincodes', HOUR_IN_SECONDS );

		return $result;
	}

	/**
	 * Toggle the serviceability status of a PIN code.
	 *
	 * @param int $id Record ID.
	 * @param int $status New status (1 or 0).
	 * @return bool
	 */
	public static function toggleStatus( int $id, int $status ) {
		return self::updatePinCode( $id, [ 'status' => $status ? 1 : 0 ] )['success'];
	}

	/**
	 * Toggle the COD availability of a PIN code.
	 *
	 * @param int $id Record ID.
	 * @param int $cod_status New COD status (1 or 0).
	 * @return bool
	 */
	public static function toggleCodStatus( int $id, int $cod_status ) {
		return self::updatePinCode( $id, [ 'cod_status' => $cod_status ? 1 : 0 ] )['success'];
	}

	/**
	 * Get paginated list of PIN codes with search and filter capabilities.
	 *
	 * @param array $args Query parameters.
	 * @return array
	 */
	public static function getPinCodesList( array $args = [] ) {
		global $wpdb;

		$page     = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;
		$per_page = isset( $args['per_page'] ) ? min( 100, max( 5, absint( $args['per_page'] ) ) ) : 20;
		$offset   = ( $page - 1 ) * $per_page;

		$table         = esc_sql( self::getTableName() );
		$where_clauses = [ '1=1' ];
		$where_values  = [];

		// Filter by search string (pincode, city, state)
		if ( ! empty( $args['search'] ) ) {
			$search_term     = mb_substr( sanitize_text_field( trim( $args['search'] ) ), 0, 100 );
			$like_pattern    = '%' . $wpdb->esc_like( $search_term ) . '%';
			$where_clauses[] = '(pincode LIKE %s OR city LIKE %s OR state LIKE %s)';
			$where_values[]  = $like_pattern;
			$where_values[]  = $like_pattern;
			$where_values[]  = $like_pattern;
		}

		// Filter by serviceability status
		if ( isset( $args['status'] ) && '' !== $args['status'] && 'all' !== $args['status'] ) {
			$where_clauses[] = 'status = %d';
			$where_values[]  = ! empty( $args['status'] ) ? 1 : 0;
		}

		// Filter by COD status
		if ( isset( $args['cod_status'] ) && '' !== $args['cod_status'] && 'all' !== $args['cod_status'] ) {
			$where_clauses[] = 'cod_status = %d';
			$where_values[]  = ! empty( $args['cod_status'] ) ? 1 : 0;
		}

		$where_sql = implode( ' AND ', $where_clauses );

		// Sanitized order by
		$allowed_order_by = [
			'id'                    => 'id',
			'pincode'               => 'pincode',
			'city'                  => 'city',
			'state'                 => 'state',
			'status'                => 'status',
			'cod_status'            => 'cod_status',
			'delivery_duration_min' => 'delivery_duration_min',
			'created_at'            => 'created_at',
		];
		$order_by = isset( $args['order_by'] ) && isset( $allowed_order_by[ $args['order_by'] ] ) ? $allowed_order_by[ $args['order_by'] ] : 'id';
		$order    = ( isset( $args['order'] ) && 'ASC' === strtoupper( trim( $args['order'] ) ) ) ? 'ASC' : 'DESC';

		// Count total records matching criteria
		if ( ! empty( $where_values ) ) {
			$count_query = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dynamic count query with prepared parameters.
			$total_items = (int) $wpdb->get_var( $wpdb->prepare( $count_query, ...$where_values ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Static count query on custom table.
			$total_items = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		}

		// Query items
		$items_query  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$order_by} {$order} LIMIT %d OFFSET %d";
		$query_params = array_merge( $where_values, [ $per_page, $offset ] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dynamic items query with prepared parameters and whitelisted ordering.
		$items = $wpdb->get_results( $wpdb->prepare( $items_query, ...$query_params ), ARRAY_A );

		$formatted_items = [];
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				$formatted_items[] = [
					'id'                    => (int) $item['id'],
					'pincode'               => (string) $item['pincode'],
					'city'                  => (string) $item['city'],
					'state'                 => (string) $item['state'],
					'status'                => (int) $item['status'],
					'cod_status'            => (int) $item['cod_status'],
					'delivery_duration_min' => (int) $item['delivery_duration_min'],
					'delivery_duration_max' => (int) $item['delivery_duration_max'],
					'processing_days'       => (int) $item['processing_days'],
					'created_at'            => (string) $item['created_at'],
					'updated_at'            => (string) $item['updated_at'],
				];
			}
		}

		$total_pages = $per_page > 0 ? (int) ceil( $total_items / $per_page ) : 1;

		return [
			'items'       => $formatted_items,
			'total'       => $total_items,
			'totalPages'  => $total_pages,
			'currentPage' => $page,
			'perPage'     => $per_page,
			'stats'       => self::getPinCodeStats(),
		];
	}

	/**
	 * Get summary counts for all PIN codes across the store.
	 *
	 * @return array
	 */
	public static function getPinCodeStats(): array {
		global $wpdb;

		$cached = wp_cache_get( 'pincode_stats', 'pinvora_pincodes' );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$table = esc_sql( self::getTableName() );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			"SELECT 
				COUNT(*) as total,
				SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as active,
				SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as inactive,
				SUM(CASE WHEN cod_status = 1 THEN 1 ELSE 0 END) as cod_available
			FROM {$table}",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$stats = [
			'total'         => isset( $row['total'] ) ? (int) $row['total'] : 0,
			'active'        => isset( $row['active'] ) ? (int) $row['active'] : 0,
			'inactive'      => isset( $row['inactive'] ) ? (int) $row['inactive'] : 0,
			'cod_available' => isset( $row['cod_available'] ) ? (int) $row['cod_available'] : 0,
		];

		wp_cache_set( 'pincode_stats', $stats, 'pinvora_pincodes', 5 * MINUTE_IN_SECONDS );

		return $stats;
	}

	/**
	 * Invalidate cached object cache and transients for a given PIN code.
	 *
	 * @param string $pin_code PIN code string.
	 * @param int    $id       Record ID (optional).
	 * @return void
	 */
	protected static function deleteCache( $pin_code, int $id = 0 ) {
		$sanitized = sanitize_key( $pin_code );
		delete_transient( Constants::TRANSIENT_PREFIX . $sanitized );
		wp_cache_delete( 'pincode_' . $sanitized, 'pinvora_pincodes' );
		if ( $id > 0 ) {
			wp_cache_delete( 'pincode_id_' . $id, 'pinvora_pincodes' );
		}
		wp_cache_delete( 'pincode_stats', 'pinvora_pincodes' );
	}
}
