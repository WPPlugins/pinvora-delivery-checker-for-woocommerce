<?php

namespace Pinvora\App\Helpers;

defined( 'ABSPATH' ) || exit;

class Session {
	/**
	 * Ensure WooCommerce customer session is active when needed.
	 *
	 * Only sets session cookie when a session is genuinely not yet started,
	 * preventing PHP session overhead or unnecessary cookies on plain page views.
	 *
	 * @return void
	 */
	public static function initSession(): void {
		if ( function_exists( 'WC' ) && is_object( WC() ) && isset( WC()->session ) ) {
			if ( method_exists( WC()->session, 'has_session' ) && ! WC()->session->has_session() ) {
				if ( method_exists( WC()->session, 'set_customer_session_cookie' ) && ! headers_sent() ) {
					WC()->session->set_customer_session_cookie( true );
				}
			}
		}
	}

	/**
	 * Retrieve a value from WooCommerce session with fallback.
	 *
	 * @param string $key Session key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get( string $key, $default = '' ) {
		if ( function_exists( 'WC' ) && is_object( WC() ) && isset( WC()->session ) && method_exists( WC()->session, 'get' ) ) {
			$val = WC()->session->get( $key, null );
			if ( null !== $val && '' !== $val ) {
				return $val;
			}
		}

		return $default;
	}

	/**
	 * Store a value in WooCommerce session.
	 *
	 * @param string $key Session key.
	 * @param mixed  $value Value to store.
	 * @return void
	 */
	public static function set( string $key, $value ): void {
		self::initSession();

		if ( function_exists( 'WC' ) && is_object( WC() ) && isset( WC()->session ) && method_exists( WC()->session, 'set' ) ) {
			WC()->session->set( $key, $value );
		}
	}

	/**
	 * Remove a value from WooCommerce session.
	 *
	 * @param string $key Session key.
	 * @return void
	 */
	public static function clear( string $key ): void {
		if ( function_exists( 'WC' ) && is_object( WC() ) && isset( WC()->session ) && method_exists( WC()->session, '__unset' ) ) {
			WC()->session->__unset( $key );
		}
	}

	/**
	 * Retrieve previously entered PIN code from session or persistent cookie.
	 *
	 * @return string Sanitized PIN code or empty string.
	 */
	public static function getSessionPinCode(): string {
		$pincode = '';

		// 1. Try WooCommerce session first
		$session_val = self::get( Constants::SESSION_PINCODE_KEY, '' );
		if ( ! empty( $session_val ) ) {
			$pincode = sanitize_text_field( $session_val );
		}

		// 2. Fall back to persistent cookie
		if ( empty( $pincode ) ) {
			$cookie_val = Input::get( Constants::SESSION_PINCODE_KEY, '', 'cookie', 'text' );
			if ( ! empty( $cookie_val ) ) {
				$pincode = sanitize_text_field( $cookie_val );
			}
		}

		return apply_filters( 'pinvora_session_pincode', $pincode );
	}

	/**
	 * Persist customer entered PIN code into session and cookie.
	 *
	 * @param string $pin_code Customer entered PIN code.
	 * @return void
	 */
	public static function setSessionPinCode( string $pin_code ): void {
		$clean_pin = sanitize_text_field( trim( $pin_code ) );
		if ( empty( $clean_pin ) ) {
			return;
		}

		// Store in WooCommerce session
		self::set( Constants::SESSION_PINCODE_KEY, $clean_pin );

		// Store in persistent cookie for 30 days
		if ( ! headers_sent() ) {
			$expire = time() + ( 30 * DAY_IN_SECONDS );
			$path   = COOKIEPATH ? COOKIEPATH : '/';
			$domain = COOKIE_DOMAIN;
			$secure = is_ssl();

			setcookie( Constants::SESSION_PINCODE_KEY, $clean_pin, $expire, $path, $domain, $secure, true );
		}
	}

	/**
	 * Clear remembered PIN code from session and cookie.
	 *
	 * @return void
	 */
	public static function clearSessionPinCode(): void {
		self::clear( Constants::SESSION_PINCODE_KEY );

		if ( ! headers_sent() ) {
			$expire = time() - HOUR_IN_SECONDS;
			$path   = COOKIEPATH ? COOKIEPATH : '/';
			$domain = COOKIE_DOMAIN;
			$secure = is_ssl();

			setcookie( Constants::SESSION_PINCODE_KEY, '', $expire, $path, $domain, $secure, true );
		}
	}
}
