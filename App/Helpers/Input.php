<?php
/**
 * Request Input helper class.
 *
 * @package Pinvora\App\Helpers
 */

namespace Pinvora\App\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class Input
 *
 * Handles reading and sanitizing request inputs from superglobals.
 */
class Input {
	/**
	 * Available request input types.
	 *
	 * @var array
	 */
	protected static $input_types = [
		'params',
		'query',
		'post',
		'cookie',
	];

	/**
	 * Available sanitization callbacks.
	 *
	 * @var array
	 */
	protected static $sanitize_callbacks = [
		'text'    => 'sanitize_text_field',
		'title'   => 'sanitize_title',
		'email'   => 'sanitize_email',
		'url'     => 'sanitize_url',
		'key'     => 'sanitize_key',
		'int'     => 'absint',
		'float'   => 'floatval',
		'content' => 'wp_kses_post',
		'html'    => 'wp_kses_post',
	];

	/**
	 * Get sanitized input from superglobal requests.
	 *
	 * Note: Nonce verification is performed by calling controllers/dispatchers (e.g. AjaxDispatcher)
	 * prior to Input::get() retrieval.
	 *
	 * @param string       $var Variable name.
	 * @param mixed        $default Default fallback value.
	 * @param string       $type Input source ('params', 'query', 'post', 'cookie').
	 * @param string|false $sanitize Sanitization method.
	 * @return mixed
	 * @throws \UnexpectedValueException If an invalid input source type is requested.
	 */
	public static function get( string $var, $default = '', string $type = 'params', $sanitize = 'text' ) {
		if ( ! in_array( $type, self::$input_types, true ) ) {
			throw new \UnexpectedValueException( 'Invalid input source type requested in Input::get' );
		}

		$raw_value = null;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Nonce verification is performed by calling dispatchers (e.g. AjaxDispatcher) before Input::get() is invoked.
		switch ( $type ) {
			case 'params':
				$raw_value = isset( $_REQUEST[ $var ] )
					? ( is_array( $_REQUEST[ $var ] )
						? map_deep( wp_unslash( $_REQUEST[ $var ] ), 'sanitize_text_field' )
						: sanitize_text_field( wp_unslash( $_REQUEST[ $var ] ) ) )
					: null;
				break;
			case 'query':
				$raw_value = isset( $_GET[ $var ] )
					? ( is_array( $_GET[ $var ] )
						? map_deep( wp_unslash( $_GET[ $var ] ), 'sanitize_text_field' )
						: sanitize_text_field( wp_unslash( $_GET[ $var ] ) ) )
					: null;
				break;
			case 'post':
				$raw_value = isset( $_POST[ $var ] )
					? ( is_array( $_POST[ $var ] )
						? map_deep( wp_unslash( $_POST[ $var ] ), 'sanitize_text_field' )
						: sanitize_text_field( wp_unslash( $_POST[ $var ] ) ) )
					: null;
				break;
			case 'cookie':
				$raw_value = isset( $_COOKIE[ $var ] )
					? ( is_array( $_COOKIE[ $var ] )
						? map_deep( wp_unslash( $_COOKIE[ $var ] ), 'sanitize_text_field' )
						: sanitize_text_field( wp_unslash( $_COOKIE[ $var ] ) ) )
					: null;
				break;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing

		if ( null === $raw_value ) {
			return $default;
		}

		if ( false === $sanitize || 'text' === $sanitize ) {
			return $raw_value;
		}

		return self::sanitize( $raw_value, $sanitize );
	}

	/**
	 * Sanitize data scalar or array.
	 *
	 * @param mixed        $value Value to sanitize.
	 * @param string|false $type Sanitization type.
	 * @return mixed
	 */
	public static function sanitize( $value, $type = 'text' ) {
		if ( false === $type ) {
			return $value;
		}

		if ( ! array_key_exists( $type, self::$sanitize_callbacks ) ) {
			return is_array( $value )
				? map_deep( $value, 'sanitize_text_field' )
				: sanitize_text_field( $value );
		}

		if ( is_array( $value ) ) {
			return self::sanitizeRecursively( $value, self::$sanitize_callbacks[ $type ] );
		}

		return call_user_func( self::$sanitize_callbacks[ $type ], $value );
	}

	/**
	 * Recursively sanitize multidimensional arrays.
	 *
	 * @param array    $data Array to sanitize.
	 * @param callable $callback Sanitizer callable.
	 * @return array
	 */
	protected static function sanitizeRecursively( array $data, $callback ) {
		$sanitized = [];

		foreach ( $data as $key => $val ) {
			$clean_key = sanitize_key( $key );
			if ( is_array( $val ) ) {
				$sanitized[ $clean_key ] = self::sanitizeRecursively( $val, $callback );
			} else {
				$sanitized[ $clean_key ] = call_user_func( $callback, $val );
			}
		}

		return $sanitized;
	}
}
