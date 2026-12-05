<?php

namespace Pinvora\App\Models;

defined( 'ABSPATH' ) || exit;

use Pinvora\App\Helpers\Constants;

class SettingsModel {
	/**
	 * Canonical weekday keys used for excluded working-day configuration.
	 *
	 * @var array<int, string>
	 */
	private const VALID_WEEKDAYS = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];

	/**
	 * Cached settings in memory to prevent duplicate get_option queries.
	 *
	 * @var array|null
	 */
	private static $settings_cache = null;

	/**
	 * Get the default plugin configuration settings.
	 *
	 * @return array
	 */
	public static function getDefaultSettings() {
		return [
			'enable_delivery_checker'  => 'yes',
			'estimate_display_mode'    => 'exact',
			'transit_mode'             => 'calendar_days',
			'default_processing_days'  => 1,
			'default_delivery_min'     => 3,
			'default_delivery_max'     => 5,
			'default_cod_status'       => 1,
			'cutoff_time'              => '14:00',
			'excluded_days'            => [ 'sun' ],
			'widget_title'             => 'Delivery & COD Availability',
			'widget_button_text'       => 'Check',
			'widget_placeholder'       => 'Enter PIN code',
			'widget_position'          => 'woocommerce_after_add_to_cart_button',
			'enable_success_message'   => 1,
			'success_message_template' => 'Estimated delivery by {max_date} ({duration}). COD: {cod_status}.',
			'unavailable_message'      => 'Delivery is not available for this location.',
			'delete_data_on_uninstall' => 'no',
		];
	}

	/**
	 * Retrieve all plugin settings merged with default values.
	 *
	 * @param bool $refresh Whether to bypass static cache.
	 * @return array
	 */
	public static function getSettings( $refresh = false ) {
		if ( null !== self::$settings_cache && ! $refresh ) {
			return self::$settings_cache;
		}

		$saved_options = get_option( Constants::OPTION_SETTINGS, [] );
		if ( ! is_array( $saved_options ) ) {
			$saved_options = [];
		}

		$defaults = self::getDefaultSettings();
		$settings = [];

		foreach ( $defaults as $key => $default_value ) {
			$settings[ $key ] = isset( $saved_options[ $key ] ) ? $saved_options[ $key ] : $default_value;
		}

		// Normalize calendar and numeric settings in case legacy or malformed values exist in wp_options.
		$settings['excluded_days']           = self::sanitizeExcludedDays( $settings['excluded_days'], $defaults['excluded_days'] );
		$settings['default_delivery_min']    = ! empty( $settings['default_delivery_min'] ) && is_numeric( $settings['default_delivery_min'] )
			? max( 1, min( 60, (int) $settings['default_delivery_min'] ) )
			: $defaults['default_delivery_min'];
		$settings['default_delivery_max']    = ! empty( $settings['default_delivery_max'] ) && is_numeric( $settings['default_delivery_max'] )
			? max( $settings['default_delivery_min'], min( 60, (int) $settings['default_delivery_max'] ) )
			: $settings['default_delivery_min'];
		$settings['default_processing_days'] = is_numeric( $settings['default_processing_days'] )
			? max( 0, min( 30, (int) $settings['default_processing_days'] ) )
			: $defaults['default_processing_days'];
		$settings['transit_mode']            = in_array( $settings['transit_mode'], [ 'calendar_days', 'working_days' ], true )
			? $settings['transit_mode']
			: $defaults['transit_mode'];
		$settings['cutoff_time']             = ( is_string( $settings['cutoff_time'] ) && preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', trim( $settings['cutoff_time'] ) ) )
			? trim( $settings['cutoff_time'] )
			: $defaults['cutoff_time'];

		self::$settings_cache = apply_filters( 'pinvora_get_settings', $settings );
		return self::$settings_cache;
	}

	/**
	 * Sanitize and deduplicate an excluded-days array against the allowed weekday keys.
	 *
	 * @param mixed $raw_days Raw excluded-days input.
	 * @param array $fallback Fallback weekday keys when input is not an array.
	 * @return array<int, string>
	 */
	public static function sanitizeExcludedDays( $raw_days, array $fallback = [ 'sun' ] ): array {
		if ( ! is_array( $raw_days ) ) {
			return $fallback;
		}

		$clean = [];
		foreach ( $raw_days as $day ) {
			if ( ! is_string( $day ) ) {
				continue;
			}
			$normalized = strtolower( trim( $day ) );
			if ( in_array( $normalized, self::VALID_WEEKDAYS, true ) ) {
				$clean[ $normalized ] = $normalized;
			}
		}

		return array_values( $clean );
	}

	/**
	 * Determine whether all seven weekdays are excluded, leaving zero working days.
	 *
	 * @param array $excluded_days Excluded weekday keys.
	 * @return bool
	 */
	public static function hasAllDaysExcluded( array $excluded_days ): bool {
		$normalized = self::sanitizeExcludedDays( $excluded_days, [] );
		return count( $normalized ) >= count( self::VALID_WEEKDAYS );
	}

	/**
	 * Validate raw settings input prior to persistence.
	 *
	 * @param array $raw_data Incoming unvalidated settings array.
	 * @return true|\WP_Error True if valid, WP_Error otherwise.
	 */
	public static function validateSettings( array $raw_data ) {
		if ( isset( $raw_data['excluded_days'] ) && is_array( $raw_data['excluded_days'] ) ) {
			$sanitized_days = self::sanitizeExcludedDays( $raw_data['excluded_days'], [] );
			if ( self::hasAllDaysExcluded( $sanitized_days ) ) {
				return new \WP_Error(
					'pinvora_all_days_excluded',
					__( 'At least one working day must remain enabled. You cannot exclude all seven days of the week.', 'pinvora-delivery-checker-for-woocommerce' )
				);
			}
		}

		return true;
	}

	/**
	 * Retrieve a specific setting value.
	 *
	 * @param string $key Setting key name.
	 * @param mixed  $default Optional fallback if key not found.
	 * @return mixed
	 */
	public static function getSetting( $key, $default = null ) {
		$settings = self::getSettings();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Check whether the delivery checker is globally enabled on the storefront.
	 *
	 * @return bool
	 */
	public static function isDeliveryCheckerEnabled(): bool {
		$enabled = self::getSetting( 'enable_delivery_checker', 'yes' );
		$is_enabled = ( 'no' !== $enabled && 0 !== $enabled && '0' !== (string) $enabled && false !== $enabled );

		return (bool) apply_filters( 'pinvora_is_delivery_checker_enabled', $is_enabled );
	}

	/**
	 * Validate, sanitize and update plugin settings in wp_options.
	 *
	 * Only strictly allowlisted and validated configuration keys are persisted.
	 *
	 * @param array $raw_data Incoming unvalidated settings array.
	 * @return array Sanitized settings that were persisted.
	 */
	public static function updateSettings( array $raw_data ) {
		$defaults = self::getDefaultSettings();
		$clean    = [];

		// Sanitize global delivery checker enable/disable setting ('yes' or 'no')
		if ( isset( $raw_data['enable_delivery_checker'] ) ) {
			$val = $raw_data['enable_delivery_checker'];
			$clean['enable_delivery_checker'] = ( 'no' === $val || 0 === $val || '0' === (string) $val || false === $val ) ? 'no' : 'yes';
		} else {
			$clean['enable_delivery_checker'] = $defaults['enable_delivery_checker'];
		}

		// Sanitize estimate display mode ('exact' or 'range')
		$clean['estimate_display_mode'] = ( isset( $raw_data['estimate_display_mode'] ) && 'range' === $raw_data['estimate_display_mode'] ) ? 'range' : 'exact';

		// Sanitize transit calculation mode ('calendar_days' or 'working_days')
		$clean['transit_mode'] = ( isset( $raw_data['transit_mode'] ) && 'working_days' === $raw_data['transit_mode'] ) ? 'working_days' : 'calendar_days';

		// Sanitize numeric options with strict bounds (matching Label.php validation limits)
		// Min delivery days: 1 to 60 days
		$delivery_min = isset( $raw_data['default_delivery_min'] ) ? absint( $raw_data['default_delivery_min'] ) : $defaults['default_delivery_min'];
		$clean['default_delivery_min'] = max( 1, min( 60, $delivery_min ) );

		// Max delivery days: 1 to 60 days, must be >= default_delivery_min
		$delivery_max = isset( $raw_data['default_delivery_max'] ) ? absint( $raw_data['default_delivery_max'] ) : $defaults['default_delivery_max'];
		$clean['default_delivery_max'] = max( 1, min( 60, $delivery_max ) );
		if ( $clean['default_delivery_max'] < $clean['default_delivery_min'] ) {
			$clean['default_delivery_max'] = $clean['default_delivery_min'];
		}

		// Processing days: 0 to 30 days
		$processing_days = isset( $raw_data['default_processing_days'] ) ? absint( $raw_data['default_processing_days'] ) : $defaults['default_processing_days'];
		$clean['default_processing_days'] = max( 0, min( 30, $processing_days ) );

		// Boolean flags: coerce to 0 or 1
		$clean['default_cod_status']     = ! empty( $raw_data['default_cod_status'] ) ? 1 : 0;
		$clean['enable_success_message'] = ! empty( $raw_data['enable_success_message'] ) ? 1 : 0;

		// Sanitize delete data on uninstall flag ('yes' or 'no')
		if ( isset( $raw_data['delete_data_on_uninstall'] ) ) {
			$del_val = $raw_data['delete_data_on_uninstall'];
			$clean['delete_data_on_uninstall'] = ( 'yes' === $del_val || 1 === $del_val || '1' === (string) $del_val || true === $del_val ) ? 'yes' : 'no';
		} else {
			$clean['delete_data_on_uninstall'] = $defaults['delete_data_on_uninstall'];
		}

		// Sanitize cutoff time (strict HH:MM 24h format regex)
		if ( ! empty( $raw_data['cutoff_time'] ) && is_string( $raw_data['cutoff_time'] ) && preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', trim( $raw_data['cutoff_time'] ) ) ) {
			$clean['cutoff_time'] = sanitize_text_field( trim( $raw_data['cutoff_time'] ) );
		} else {
			$clean['cutoff_time'] = $defaults['cutoff_time'];
		}

		// Sanitize excluded days array against allowlist with strict comparison and deduplication.
		if ( isset( $raw_data['excluded_days'] ) && is_array( $raw_data['excluded_days'] ) ) {
			$clean['excluded_days'] = self::sanitizeExcludedDays( $raw_data['excluded_days'], [] );
		} else {
			$clean['excluded_days'] = $defaults['excluded_days'];
		}

		// Never persist a configuration with all seven weekdays disabled (leaves zero working days).
		if ( self::hasAllDaysExcluded( $clean['excluded_days'] ) ) {
			$existing_options  = get_option( Constants::OPTION_SETTINGS, [] );
			$existing_excluded = ( is_array( $existing_options ) && isset( $existing_options['excluded_days'] ) && is_array( $existing_options['excluded_days'] ) )
				? self::sanitizeExcludedDays( $existing_options['excluded_days'], $defaults['excluded_days'] )
				: $defaults['excluded_days'];

			$clean['excluded_days'] = self::hasAllDaysExcluded( $existing_excluded )
				? $defaults['excluded_days']
				: $existing_excluded;
		}

		// Sanitize widget texts with max lengths matching Label.php validation constraints
		// Widget title: max 120 chars
		$widget_title = ( isset( $raw_data['widget_title'] ) && is_string( $raw_data['widget_title'] ) && '' !== trim( $raw_data['widget_title'] ) )
			? sanitize_text_field( trim( $raw_data['widget_title'] ) )
			: $defaults['widget_title'];
		$clean['widget_title'] = mb_substr( $widget_title, 0, 120 );

		// Widget button text: max 60 chars
		$widget_button_text = ( isset( $raw_data['widget_button_text'] ) && is_string( $raw_data['widget_button_text'] ) && '' !== trim( $raw_data['widget_button_text'] ) )
			? sanitize_text_field( trim( $raw_data['widget_button_text'] ) )
			: $defaults['widget_button_text'];
		$clean['widget_button_text'] = mb_substr( $widget_button_text, 0, 60 );

		// Widget placeholder: max 60 chars
		$widget_placeholder = ( isset( $raw_data['widget_placeholder'] ) && is_string( $raw_data['widget_placeholder'] ) && '' !== trim( $raw_data['widget_placeholder'] ) )
			? sanitize_text_field( trim( $raw_data['widget_placeholder'] ) )
			: $defaults['widget_placeholder'];
		$clean['widget_placeholder'] = mb_substr( $widget_placeholder, 0, 60 );

		// Sanitize widget placement position hook against allowlist
		$allowed_positions = [
			'woocommerce_before_add_to_cart_button',
			'woocommerce_after_add_to_cart_button',
			'woocommerce_before_add_to_cart_form',
			'woocommerce_after_add_to_cart_form',
			'woocommerce_single_product_summary',
			'woocommerce_product_meta_end',
			'shortcode_only',
		];
		$position = ( isset( $raw_data['widget_position'] ) && is_string( $raw_data['widget_position'] ) )
			? sanitize_text_field( trim( $raw_data['widget_position'] ) )
			: $defaults['widget_position'];
		$clean['widget_position'] = in_array( $position, $allowed_positions, true ) ? $position : $defaults['widget_position'];

		// Success message template: preserve {placeholder} tokens while sanitizing tags, max 500 chars
		$tpl = ( isset( $raw_data['success_message_template'] ) && is_string( $raw_data['success_message_template'] ) && '' !== trim( $raw_data['success_message_template'] ) )
			? sanitize_text_field( trim( $raw_data['success_message_template'] ) )
			: $defaults['success_message_template'];
		$clean['success_message_template'] = mb_substr( $tpl, 0, 500 );

		// Unavailable message: max 500 chars
		$unavail = ( isset( $raw_data['unavailable_message'] ) && is_string( $raw_data['unavailable_message'] ) && '' !== trim( $raw_data['unavailable_message'] ) )
			? sanitize_text_field( trim( $raw_data['unavailable_message'] ) )
			: $defaults['unavailable_message'];
		$clean['unavailable_message'] = mb_substr( $unavail, 0, 500 );

		// Persist in WordPress database
		update_option( Constants::OPTION_SETTINGS, $clean );
		self::$settings_cache = $clean;

		return $clean;
	}
}
