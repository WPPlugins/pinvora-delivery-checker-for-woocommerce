<?php

namespace Pinvora\App\Models;

defined( 'ABSPATH' ) || exit;

class DeliveryCalculator {
	/**
	 * Maximum calendar days to search when locating the next single working or deliverable day.
	 *
	 * @var int
	 */
	private const MAX_SINGLE_DAY_SEARCH = 366;

	/**
	 * Maximum calendar-day horizon when advancing multiple working days.
	 *
	 * @var int
	 */
	private const MAX_WORKING_DAYS_SEARCH = 1095;

	/**
	 * Calculate delivery estimate, duration, and COD availability for a given PIN code.
	 *
	 * Single source of truth for all delivery calculations in Pinvora:
	 * 1. Determine Dispatch Date based on current time, order cut-off, processing days, and working calendar.
	 * 2. Calculate Minimum Delivery Date from dispatch date using transit duration rules.
	 * 3. Calculate Maximum Delivery Date from dispatch date using transit duration rules.
	 * 4. Apply delivery calendar rules (e.g. advance non-deliverable Sundays/holidays to next deliverable day).
	 *
	 * @param string                  $pin_code Customer entered PIN code.
	 * @param int                     $product_id Optional WooCommerce product ID.
	 * @param \DateTimeInterface|null $base_time Optional base time (defaults to site current time).
	 * @return array Calculated delivery result object.
	 */
	public static function calculateDelivery( string $pin_code, int $product_id = 0, $base_time = null ) {
		$trimmed_pincode = trim( $pin_code );
		if ( wp_strip_all_tags( $trimmed_pincode ) !== $trimmed_pincode ) {
			return [
				'is_serviceable' => false,
				'pincode'        => sanitize_text_field( $trimmed_pincode ),
				'message'        => __( 'Please enter a valid PIN code.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		$clean_pincode = sanitize_text_field( $trimmed_pincode );
		$clean_pincode = preg_replace( '/\s+/', ' ', $clean_pincode );

		if ( empty( $clean_pincode ) || strlen( $clean_pincode ) > 10 || ! preg_match( '/^[a-zA-Z0-9\s\-]{3,10}$/', $clean_pincode ) ) {
			return [
				'is_serviceable' => false,
				'pincode'        => $clean_pincode,
				'message'        => __( 'Please enter a valid PIN code.', 'pinvora-delivery-checker-for-woocommerce' ),
			];
		}

		// Allow Pro to pre-filter or override calculation early
		$pre_result = apply_filters( 'pinvora_pre_calculate_delivery', null, $clean_pincode, $product_id );
		if ( null !== $pre_result ) {
			return $pre_result;
		}

		// Step 1: Look up PIN code record in custom table & global settings
		$pin_record = PinCodeModel::getPinCodeByCode( $clean_pincode );
		$settings   = SettingsModel::getSettings();

		// Check serviceability
		$is_serviceable = false;
		if ( $pin_record && ! empty( $pin_record['status'] ) ) {
			$is_serviceable = true;
		}

		$is_serviceable = apply_filters( 'pinvora_is_pincode_serviceable', $is_serviceable, $clean_pincode, $product_id, $pin_record );

		if ( ! $is_serviceable ) {
			$unavailable_msg = $settings['unavailable_message'] ?? 'Delivery is not available for this location.';
			if ( 'Delivery is not available for this location.' === $unavailable_msg ) {
				$unavailable_msg = __( 'Delivery is not available for this location.', 'pinvora-delivery-checker-for-woocommerce' );
			}

			return [
				'is_serviceable' => false,
				'pincode'        => $clean_pincode,
				'city'           => $pin_record['city'] ?? '',
				'state'          => $pin_record['state'] ?? '',
				'message'        => $unavailable_msg,
			];
		}

		// Step 2: Retrieve transit durations (min and max days)
		$default_min = ! empty( $settings['default_delivery_min'] ) ? absint( $settings['default_delivery_min'] ) : 3;
		$min_days    = ! empty( $pin_record['delivery_duration_min'] )
			? absint( $pin_record['delivery_duration_min'] )
			: $default_min;

		if ( ! empty( $pin_record['delivery_duration_max'] ) ) {
			$max_days = absint( $pin_record['delivery_duration_max'] );
		} elseif ( ! empty( $pin_record['delivery_duration_min'] ) ) {
			// Specific PIN code only configured minimum: exact single-day promise
			$max_days = $min_days;
		} elseif ( ! empty( $settings['default_delivery_max'] ) && absint( $settings['default_delivery_max'] ) > $min_days ) {
			$max_days = absint( $settings['default_delivery_max'] );
		} else {
			$max_days = $min_days;
		}

		if ( $max_days < $min_days ) {
			$max_days = $min_days;
		}

		$display_mode = ( $max_days > $min_days ) ? 'range' : 'exact';

		if ( $max_days > $min_days ) {
			$duration_text = sprintf(
				/* translators: 1: Minimum delivery days, 2: Maximum delivery days */
				__( 'Delivery in %1$d–%2$d days', 'pinvora-delivery-checker-for-woocommerce' ),
				$min_days,
				$max_days
			);
		} else {
			$duration_text = sprintf(
				/* translators: %d: Number of delivery days */
				__( 'Delivery within %d days', 'pinvora-delivery-checker-for-woocommerce' ),
				$min_days
			);
		}

		// Step 3: Retrieve processing days
		$processing_days = 0;
		if ( ! empty( $pin_record['processing_days'] ) ) {
			$processing_days = absint( $pin_record['processing_days'] );
		} else {
			$processing_days = absint( $settings['default_processing_days'] ?? 1 );
		}

		$processing_days = max( 0, (int) apply_filters( 'pinvora_processing_days', $processing_days, $clean_pincode, $product_id, $pin_record ) );

		// Step 4: Determine COD availability
		$is_cod_available = false;
		if ( isset( $pin_record['cod_status'] ) ) {
			$is_cod_available = ! empty( $pin_record['cod_status'] );
		} else {
			$is_cod_available = ! empty( $settings['default_cod_status'] );
		}

		$is_cod_available = (bool) apply_filters( 'pinvora_is_cod_available', $is_cod_available, $clean_pincode, $product_id );

		// Step 5: Establish current site date/time and calendar rules
		if ( $base_time instanceof \DateTimeInterface ) {
			$current_time = new \DateTime( $base_time->format( 'Y-m-d H:i:s' ), $base_time->getTimezone() );
		} else {
			$now          = current_datetime();
			$current_time = new \DateTime( $now->format( 'Y-m-d H:i:s' ), $now->getTimezone() );
		}

		$cutoff_time_str = ( ! empty( $settings['cutoff_time'] ) && is_string( $settings['cutoff_time'] ) ) ? $settings['cutoff_time'] : '14:00';
		$excluded_days   = isset( $settings['excluded_days'] ) && is_array( $settings['excluded_days'] )
			? $settings['excluded_days']
			: [ 'sun' ];
		$excluded_days   = self::normalizeExcludedDays( apply_filters( 'pinvora_excluded_days', $excluded_days, $clean_pincode, $product_id ) );

		if ( SettingsModel::hasAllDaysExcluded( $excluded_days ) ) {
			return self::buildUnavailableScheduleResult( $clean_pincode, $pin_record );
		}

		$transit_mode = ! empty( $settings['transit_mode'] ) ? $settings['transit_mode'] : 'calendar_days';
		$transit_mode = (string) apply_filters( 'pinvora_transit_mode', $transit_mode, $clean_pincode, $product_id );
		if ( 'working_days' !== $transit_mode ) {
			$transit_mode = 'calendar_days';
		}

		// Step 6: Determine Dispatch Date (Single Source of Truth)
		$is_past_cutoff = false;
		$dispatch_found = false;
		$dispatch_date  = self::resolveDispatchDate(
			$current_time,
			$processing_days,
			$cutoff_time_str,
			$excluded_days,
			$is_past_cutoff,
			$dispatch_found
		);

		if ( ! $dispatch_found ) {
			return self::buildUnavailableScheduleResult( $clean_pincode, $pin_record );
		}

		// Step 7: Calculate Minimum and Maximum Delivery Dates
		$min_found         = false;
		$max_found         = false;
		$min_delivery_date = self::resolveDeliveryDate( $dispatch_date, $min_days, $transit_mode, $excluded_days, $min_found );
		$max_delivery_date = self::resolveDeliveryDate( $dispatch_date, $max_days, $transit_mode, $excluded_days, $max_found );

		if ( ! $min_found || ! $max_found ) {
			return self::buildUnavailableScheduleResult( $clean_pincode, $pin_record );
		}

		// Ensure max delivery date is never earlier than min delivery date
		if ( $max_delivery_date < $min_delivery_date ) {
			$max_delivery_date = clone $min_delivery_date;
		}

		// Step 8: Format display dates and compose response
		$date_format             = get_option( 'date_format', 'F j, Y' );
		$min_date_formatted      = wp_date( $date_format, $min_delivery_date->getTimestamp(), $min_delivery_date->getTimezone() );
		$max_date_formatted      = wp_date( $date_format, $max_delivery_date->getTimestamp(), $max_delivery_date->getTimezone() );
		$dispatch_date_formatted = wp_date( $date_format, $dispatch_date->getTimestamp(), $dispatch_date->getTimezone() );

		// Processing description text
		$processing_text = '';
		if ( $processing_days > 0 ) {
			$processing_text = sprintf(
				/* translators: %d: Number of working days */
				_n( 'Ships in %d working day', 'Ships in %d working days', $processing_days, 'pinvora-delivery-checker-for-woocommerce' ),
				$processing_days
			);
		} else {
			$processing_text = __( 'Same-day dispatch', 'pinvora-delivery-checker-for-woocommerce' );
		}

		// Compose response message from template
		$template = $settings['success_message_template'] ?? 'Estimated delivery by {max_date} ({duration}). COD: {cod_status}.';
		if ( 'Estimated delivery by {max_date} ({duration}). COD: {cod_status}.' === $template ) {
			$template = __( 'Estimated delivery by {max_date} ({duration}). COD: {cod_status}.', 'pinvora-delivery-checker-for-woocommerce' );
		}

		$cod_status_text = $is_cod_available
			? __( 'Available', 'pinvora-delivery-checker-for-woocommerce' )
			: __( 'Not Available', 'pinvora-delivery-checker-for-woocommerce' );

		$message = str_replace(
			[ '{min_date}', '{max_date}', '{delivery_date}', '{duration}', '{processing_text}', '{cod_status}', '{dispatch_date}' ],
			[ $min_date_formatted, $max_date_formatted, $max_date_formatted, $duration_text, $processing_text, $cod_status_text, $dispatch_date_formatted ],
			$template
		);

		$result = [
			'is_serviceable'        => true,
			'pincode'               => $clean_pincode,
			'city'                  => $pin_record['city'] ?? '',
			'state'                 => $pin_record['state'] ?? '',
			'dispatch_date'         => $dispatch_date->format( 'Y-m-d' ),
			'dispatch_date_display' => $dispatch_date_formatted,
			'min_date'              => $min_delivery_date->format( 'Y-m-d' ),
			'max_date'              => $max_delivery_date->format( 'Y-m-d' ),
			'min_date_display'      => $min_date_formatted,
			'max_date_display'      => $max_date_formatted,
			'duration_days'         => $duration_text,
			'processing_days'       => $processing_days,
			'processing_text'       => $processing_text,
			'is_cod_available'      => $is_cod_available,
			'is_past_cutoff'        => $is_past_cutoff,
			'display_mode'          => $display_mode,
			'message'               => $message,
		];

		return apply_filters( 'pinvora_calculate_delivery_result', $result, $clean_pincode, $product_id, $pin_record );
	}

	/**
	 * Determine the dispatch date based on current time, order cut-off, processing days, and working calendar.
	 *
	 * Order cut-off time determines whether the current day can be utilized for warehouse processing.
	 * If cut-off has passed or if today is an excluded non-working day, fulfillment operations begin
	 * on the next eligible working day.
	 *
	 * Processing time rules:
	 * - 0 days: Ships today (if before cut-off and today is a working day; otherwise next working day).
	 * - 1 day: Ships next working day.
	 * - N days: Ships after N working days.
	 *
	 * @param \DateTimeInterface $current_time Store current time.
	 * @param int                $processing_days Configured warehouse processing days.
	 * @param string             $cutoff_time_str Cut-off time in HH:MM format (e.g. '14:00').
	 * @param array              $excluded_days Excluded non-working days (e.g. ['sun']).
	 * @param bool               $is_past_cutoff Output flag indicating if order cut-off was exceeded.
	 * @return \DateTime Dispatch date.
	 */
	public static function calculateDispatchDate(
		\DateTimeInterface $current_time,
		int $processing_days,
		string $cutoff_time_str = '14:00',
		array $excluded_days = [ 'sun' ],
		bool &$is_past_cutoff = false
	): \DateTime {
		$found = false;
		return self::resolveDispatchDate(
			$current_time,
			$processing_days,
			$cutoff_time_str,
			$excluded_days,
			$is_past_cutoff,
			$found
		);
	}

	/**
	 * Calculate delivery date from dispatch date given transit days and calendar rules.
	 *
	 * In standard ecommerce delivery ('calendar_days' mode):
	 * - Packages transit across continuous calendar days.
	 * - Excluded days (e.g. Sundays, public holidays) are NOT skipped during transit.
	 * - If the final delivery date lands on an excluded non-deliverable day,
	 *   the delivery date rolls forward to the next eligible deliverable day.
	 *
	 * In business delivery ('working_days' mode):
	 * - Packages transit strictly on working days, skipping non-working days during transit.
	 *
	 * @param \DateTimeInterface $dispatch_date The date the parcel is dispatched from warehouse.
	 * @param int                $transit_days Number of transit duration days.
	 * @param string             $transit_mode 'calendar_days' or 'working_days'.
	 * @param array              $excluded_days Non-deliverable days (e.g. ['sun']).
	 * @return \DateTime Final delivery date.
	 */
	public static function calculateDeliveryDate(
		\DateTimeInterface $dispatch_date,
		int $transit_days,
		string $transit_mode = 'calendar_days',
		array $excluded_days = [ 'sun' ]
	): \DateTime {
		$found = false;
		return self::resolveDeliveryDate(
			$dispatch_date,
			$transit_days,
			$transit_mode,
			$excluded_days,
			$found
		);
	}

	/**
	 * Advance date to the next eligible deliverable day if currently on a non-deliverable day.
	 *
	 * @param \DateTimeInterface $date Date to check.
	 * @param array              $excluded_days Excluded days.
	 * @return \DateTime Deliverable date.
	 */
	public static function ensureDeliverableDay( \DateTimeInterface $date, array $excluded_days = [ 'sun' ] ): \DateTime {
		$found = false;
		return self::findDeliverableDay( $date, $excluded_days, $found );
	}

	/**
	 * Check if a date is eligible for courier delivery.
	 *
	 * @param \DateTimeInterface $date Date to check.
	 * @param array              $excluded_days Excluded days.
	 * @return bool
	 */
	public static function isDeliverableDay( \DateTimeInterface $date, array $excluded_days = [ 'sun' ] ): bool {
		$normalized_excluded = self::normalizeExcludedDays( $excluded_days );
		$day_of_week         = strtolower( $date->format( 'D' ) );

		if ( in_array( $day_of_week, $normalized_excluded, true ) ) {
			return false;
		}

		// Filter for courier deliverable day
		$is_deliverable = apply_filters( 'pinvora_is_deliverable_day', true, $date, $normalized_excluded );
		if ( ! $is_deliverable ) {
			return false;
		}

		// General holiday check
		$is_working = apply_filters( 'pinvora_is_working_day', true, $date );
		if ( ! $is_working ) {
			return false;
		}

		return true;
	}

	/**
	 * Check if a date is an eligible working day for warehouse processing.
	 *
	 * @param \DateTimeInterface $date Date to check.
	 * @param array              $excluded_days Excluded non-working days.
	 * @return bool
	 */
	public static function isWorkingDay( \DateTimeInterface $date, array $excluded_days = [ 'sun' ] ): bool {
		$normalized_excluded = self::normalizeExcludedDays( $excluded_days );
		$day_of_week         = strtolower( $date->format( 'D' ) );

		if ( in_array( $day_of_week, $normalized_excluded, true ) ) {
			return false;
		}

		$is_working = apply_filters( 'pinvora_is_working_day', true, $date );
		if ( ! $is_working ) {
			return false;
		}

		return true;
	}

	/**
	 * Find the immediate next eligible working day from a given date.
	 *
	 * @param \DateTimeInterface $date Starting date.
	 * @param array              $excluded_days Excluded days.
	 * @return \DateTime Next working day.
	 */
	public static function getNextWorkingDay( \DateTimeInterface $date, array $excluded_days = [ 'sun' ] ): \DateTime {
		$found = false;
		return self::findNextWorkingDay( $date, $excluded_days, $found );
	}

	/**
	 * Advance a date by a given number of working days, skipping excluded days and holidays.
	 *
	 * @param \DateTimeInterface $start_date Date to advance from.
	 * @param int                $days Number of working days to add.
	 * @param array              $excluded_days Days to skip (e.g. ['sun', 'sat']).
	 * @return \DateTime
	 */
	public static function addWorkingDays( \DateTimeInterface $start_date, int $days, array $excluded_days = [ 'sun' ] ): \DateTime {
		$found = false;
		return self::addWorkingDaysBounded( $start_date, $days, $excluded_days, $found );
	}

	/**
	 * Build a safe, non-serviceable response when no valid delivery date exists.
	 *
	 * @param string     $clean_pincode Sanitized PIN code.
	 * @param array|null $pin_record Optional PIN code record.
	 * @return array
	 */
	private static function buildUnavailableScheduleResult( string $clean_pincode, $pin_record ): array {
		return [
			'is_serviceable' => false,
			'pincode'        => $clean_pincode,
			'city'           => is_array( $pin_record ) ? ( $pin_record['city'] ?? '' ) : '',
			'state'          => is_array( $pin_record ) ? ( $pin_record['state'] ?? '' ) : '',
			'message'        => __( 'Delivery is currently unavailable based on the store delivery schedule.', 'pinvora-delivery-checker-for-woocommerce' ),
		];
	}

	/**
	 * Normalize excluded weekday keys to a deduplicated array of valid 3-letter day names.
	 *
	 * @param mixed $excluded_days Raw excluded-days input.
	 * @return array<int, string>
	 */
	private static function normalizeExcludedDays( $excluded_days ): array {
		return SettingsModel::sanitizeExcludedDays( $excluded_days, [ 'sun' ] );
	}

	/**
	 * Resolve dispatch date within bounded calendar search limits.
	 *
	 * @param \DateTimeInterface $current_time Store current time.
	 * @param int                $processing_days Warehouse processing days.
	 * @param string             $cutoff_time_str Cut-off time in HH:MM format.
	 * @param array              $excluded_days Excluded weekday keys.
	 * @param bool               $is_past_cutoff Output flag indicating if cut-off was exceeded.
	 * @param bool               $found Output flag indicating whether a valid dispatch date was resolved.
	 * @return \DateTime
	 */
	private static function resolveDispatchDate(
		\DateTimeInterface $current_time,
		int $processing_days,
		string $cutoff_time_str,
		array $excluded_days,
		bool &$is_past_cutoff,
		bool &$found
	): \DateTime {
		$dispatch_base       = new \DateTime( $current_time->format( 'Y-m-d' ), $current_time->getTimezone() );
		$is_past_cutoff      = false;
		$normalized_excluded = self::normalizeExcludedDays( $excluded_days );

		// Evaluate cut-off time (strict 24h HH:MM check)
		if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( $cutoff_time_str ), $matches ) ) {
			$cutoff_hour   = (int) $matches[1];
			$cutoff_minute = (int) $matches[2];

			$current_hour   = (int) $current_time->format( 'G' );
			$current_minute = (int) $current_time->format( 'i' );

			if ( $current_hour > $cutoff_hour || ( $current_hour === $cutoff_hour && $current_minute >= $cutoff_minute ) ) {
				$is_past_cutoff = true;
			}
		}

		if ( SettingsModel::hasAllDaysExcluded( $normalized_excluded ) ) {
			$found = false;
			return $dispatch_base;
		}

		$is_today_working = self::isWorkingDay( $dispatch_base, $normalized_excluded );

		if ( ! $is_today_working || $is_past_cutoff ) {
			$next_found    = false;
			$dispatch_base = self::findNextWorkingDay( $dispatch_base, $normalized_excluded, $next_found );
			if ( ! $next_found ) {
				$found = false;
				return $dispatch_base;
			}
		}

		if ( $processing_days > 0 ) {
			return self::addWorkingDaysBounded( $dispatch_base, $processing_days, $normalized_excluded, $found );
		}

		$found = true;
		return $dispatch_base;
	}

	/**
	 * Resolve delivery date within bounded calendar search limits.
	 *
	 * @param \DateTimeInterface $dispatch_date Dispatch date.
	 * @param int                $transit_days Transit duration days.
	 * @param string             $transit_mode 'calendar_days' or 'working_days'.
	 * @param array              $excluded_days Excluded weekday keys.
	 * @param bool               $found Output flag indicating whether a valid delivery date was resolved.
	 * @return \DateTime
	 */
	private static function resolveDeliveryDate(
		\DateTimeInterface $dispatch_date,
		int $transit_days,
		string $transit_mode,
		array $excluded_days,
		bool &$found
	): \DateTime {
		$delivery_date       = new \DateTime( $dispatch_date->format( 'Y-m-d' ), $dispatch_date->getTimezone() );
		$normalized_excluded = self::normalizeExcludedDays( $excluded_days );

		if ( SettingsModel::hasAllDaysExcluded( $normalized_excluded ) ) {
			$found = false;
			return $delivery_date;
		}

		if ( $transit_days <= 0 ) {
			return self::findDeliverableDay( $delivery_date, $normalized_excluded, $found );
		}

		if ( 'working_days' === $transit_mode ) {
			$add_found     = false;
			$delivery_date = self::addWorkingDaysBounded( $delivery_date, $transit_days, $normalized_excluded, $add_found );
			if ( ! $add_found ) {
				$found = false;
				return $delivery_date;
			}
			return self::findDeliverableDay( $delivery_date, $normalized_excluded, $found );
		}

		if ( $transit_days > self::MAX_WORKING_DAYS_SEARCH ) {
			$found = false;
			return $delivery_date;
		}

		// Calendar days mode (standard courier transit across calendar days)
		$delivery_date->modify( "+{$transit_days} days" );

		return self::findDeliverableDay( $delivery_date, $normalized_excluded, $found );
	}

	/**
	 * Advance date to the next eligible deliverable day within a bounded horizon.
	 *
	 * @param \DateTimeInterface $date Date to check.
	 * @param array              $excluded_days Excluded days.
	 * @param bool               $found Output flag indicating whether a deliverable day was found.
	 * @return \DateTime
	 */
	private static function findDeliverableDay( \DateTimeInterface $date, array $excluded_days, bool &$found ): \DateTime {
		$normalized_excluded = self::normalizeExcludedDays( $excluded_days );
		$delivery_date       = new \DateTime( $date->format( 'Y-m-d' ), $date->getTimezone() );

		if ( SettingsModel::hasAllDaysExcluded( $normalized_excluded ) ) {
			$found = false;
			return $delivery_date;
		}

		$attempts = 0;
		while ( ! self::isDeliverableDay( $delivery_date, $normalized_excluded ) ) {
			if ( $attempts >= self::MAX_SINGLE_DAY_SEARCH ) {
				$found = false;
				return new \DateTime( $date->format( 'Y-m-d' ), $date->getTimezone() );
			}
			$delivery_date->modify( '+1 day' );
			$attempts++;
		}

		$found = true;
		return $delivery_date;
	}

	/**
	 * Find the immediate next eligible working day within a bounded horizon.
	 *
	 * @param \DateTimeInterface $date Starting date.
	 * @param array              $excluded_days Excluded days.
	 * @param bool               $found Output flag indicating whether a working day was found.
	 * @return \DateTime
	 */
	private static function findNextWorkingDay( \DateTimeInterface $date, array $excluded_days, bool &$found ): \DateTime {
		$normalized_excluded = self::normalizeExcludedDays( $excluded_days );
		$next                = new \DateTime( $date->format( 'Y-m-d' ), $date->getTimezone() );

		if ( SettingsModel::hasAllDaysExcluded( $normalized_excluded ) ) {
			$found = false;
			return $next;
		}

		$attempts = 0;
		do {
			if ( $attempts >= self::MAX_SINGLE_DAY_SEARCH ) {
				$found = false;
				return new \DateTime( $date->format( 'Y-m-d' ), $date->getTimezone() );
			}
			$next->modify( '+1 day' );
			$attempts++;
		} while ( ! self::isWorkingDay( $next, $normalized_excluded ) );

		$found = true;
		return $next;
	}

	/**
	 * Advance a date by a given number of working days within a bounded horizon.
	 *
	 * @param \DateTimeInterface $start_date Date to advance from.
	 * @param int                $days Number of working days to add.
	 * @param array              $excluded_days Excluded days.
	 * @param bool               $found Output flag indicating whether all working days were resolved.
	 * @return \DateTime
	 */
	private static function addWorkingDaysBounded( \DateTimeInterface $start_date, int $days, array $excluded_days, bool &$found ): \DateTime {
		$normalized_excluded = self::normalizeExcludedDays( $excluded_days );
		$date                = new \DateTime( $start_date->format( 'Y-m-d' ), $start_date->getTimezone() );

		if ( $days <= 0 ) {
			$found = true;
			return $date;
		}

		if ( SettingsModel::hasAllDaysExcluded( $normalized_excluded ) ) {
			$found = false;
			return $date;
		}

		$max_iterations = min( self::MAX_WORKING_DAYS_SEARCH, max( self::MAX_SINGLE_DAY_SEARCH, $days * 7 + self::MAX_SINGLE_DAY_SEARCH ) );
		$iterations     = 0;

		while ( $days > 0 ) {
			if ( $iterations >= $max_iterations ) {
				$found = false;
				return new \DateTime( $start_date->format( 'Y-m-d' ), $start_date->getTimezone() );
			}

			$date->modify( '+1 day' );
			$iterations++;

			if ( ! self::isWorkingDay( $date, $normalized_excluded ) ) {
				continue;
			}

			$days--;
		}

		$found = true;
		return $date;
	}
}
