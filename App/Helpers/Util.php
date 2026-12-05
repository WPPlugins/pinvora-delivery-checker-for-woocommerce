<?php

namespace Pinvora\App\Helpers;

defined( 'ABSPATH' ) || exit;

class Util {
	/**
	 * Safely render a PHP template with variable extraction and output buffering.
	 *
	 * @param string $file Absolute path to the template file.
	 * @param array  $data Associative array of variables to pass into template.
	 * @param bool   $display Whether to echo the output directly or return as string.
	 * @return string|void
	 */
	public static function renderTemplate( string $file, array $data = [], bool $display = true ) {
		$content = '';

		if ( file_exists( $file ) ) {
			$renderer = static function ( string $__file, array $__data ): string {
				foreach ( $__data as $__key => $__value ) {
					if ( is_string( $__key ) && preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/', $__key ) && ! in_array( $__key, [ '__file', '__data', '__key', '__value' ], true ) ) {
						${$__key} = $__value;
					}
				}
				ob_start();
				include $__file;
				return (string) ob_get_clean();
			};

			$content = $renderer( $file, $data );
		}

		if ( $display ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $content;
		} else {
			return $content;
		}
	}

	/**
	 * Format date based on WordPress site settings.
	 *
	 * @param string|\DateTimeInterface $date Date string or DateTime object.
	 * @param string                    $format Optional custom format. Defaults to site date format.
	 * @return string
	 */
	public static function formatDate( $date, $format = '' ) {
		if ( empty( $format ) ) {
			$format = get_option( 'date_format', 'F j, Y' );
		}

		if ( is_string( $date ) ) {
			$timestamp = strtotime( $date );
			return wp_date( $format, $timestamp );
		}

		if ( $date instanceof \DateTimeInterface ) {
			return wp_date( $format, $date->getTimestamp() );
		}

		return '';
	}
}
