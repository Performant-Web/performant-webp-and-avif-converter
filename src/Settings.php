<?php
/**
 * The plugin's one settings option: defaults, validation and developer filters (F7, SPEC §9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion;

use WP_Error;

/**
 * Reads and writes perfconv_settings. The screen and the REST route (their own components) check manage_options;
 * this class does not.
 */
final class Settings {

	const OPTION          = 'perfconv_settings';
	const MIN_QUALITY     = 1;
	const MAX_QUALITY     = 100;
	const DEFAULT_QUALITY = 80;

	/**
	 * Formats this plugin can make, in the order they are offered.
	 *
	 * @var string[]
	 */
	const FORMATS = array( 'avif', 'webp' );

	/**
	 * The stored option merged over the defaults. Unknown keys are not returned.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = self::defaults();

		foreach ( array( 'on_upload', 'webp_quality', 'avif_quality', 'keep_data' ) as $key ) {
			if ( array_key_exists( $key, $stored ) ) {
				$out[ $key ] = $stored[ $key ];
			}
		}
		if ( isset( $stored['formats'] ) && is_array( $stored['formats'] ) ) {
			foreach ( self::FORMATS as $format ) {
				if ( array_key_exists( $format, $stored['formats'] ) ) {
					$out['formats'][ $format ] = (bool) $stored['formats'][ $format ];
				}
			}
		}
		return $out;
	}

	/**
	 * Validate and store the given values, merged over the current settings. Nothing is stored if any value is refused.
	 *
	 * @param array<string, mixed> $input Values by key; keys not listed here are ignored.
	 * @return true|WP_Error
	 */
	public static function update( array $input ) {
		$settings = self::get();

		foreach ( array( 'webp_quality', 'avif_quality' ) as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$quality = self::whole_number( $input[ $key ] );
			if ( null === $quality ) {
				return new WP_Error( 'perfconv_bad_quality', __( 'Quality must be a whole number from 1 to 100.', 'performant-webp-and-avif-converter' ) );
			}
			$settings[ $key ] = $quality;
		}

		foreach ( array( 'on_upload', 'keep_data' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$settings[ $key ] = (bool) $input[ $key ];
			}
		}

		if ( isset( $input['formats'] ) && is_array( $input['formats'] ) ) {
			foreach ( self::FORMATS as $format ) {
				if ( array_key_exists( $format, $input['formats'] ) ) {
					$settings['formats'][ $format ] = (bool) $input['formats'][ $format ];
				}
			}
		}

		// Autoload off: the settings are read only on upload and on the settings screen, not on every page.
		update_option( self::OPTION, $settings, false );
		return true;
	}

	/**
	 * The quality for a format, clamped to 1 to 100 after the perfconv_quality filter.
	 *
	 * @param string $format 'webp' or 'avif'.
	 * @return int
	 */
	public static function quality( string $format ): int {
		$settings = self::get();
		$stored   = $settings[ $format . '_quality' ] ?? self::DEFAULT_QUALITY;

		$quality = (int) apply_filters( 'perfconv_quality', $stored, $format );
		return max( self::MIN_QUALITY, min( self::MAX_QUALITY, $quality ) );
	}

	/**
	 * The formats switched on, in the order avif, webp. The perfconv_formats filter may remove formats, not add them.
	 *
	 * @return string[]
	 */
	public static function formats(): array {
		$on      = self::get()['formats'];
		$enabled = array();
		foreach ( self::FORMATS as $format ) {
			if ( ! empty( $on[ $format ] ) ) {
				$enabled[] = $format;
			}
		}

		$filtered = apply_filters( 'perfconv_formats', $enabled );
		return array_values( array_intersect( self::FORMATS, (array) $filtered ) );
	}

	/**
	 * The defaults; a copy, so callers cannot change them.
	 *
	 * @return array<string, mixed>
	 */
	private static function defaults(): array {
		return array(
			'on_upload'    => true,
			'webp_quality' => self::DEFAULT_QUALITY,
			'avif_quality' => 60,
			'formats'      => array(
				'webp' => true,
				'avif' => true,
			),
			'keep_data'    => false,
		);
	}

	/**
	 * A quality as an int from 1 to 100, or null when it is not a whole number in that range.
	 *
	 * @param mixed $value The submitted value (forms send strings).
	 * @return int|null
	 */
	private static function whole_number( $value ): ?int {
		if ( is_string( $value ) && ctype_digit( $value ) ) {
			$value = (int) $value;
		} elseif ( is_float( $value ) && floor( $value ) === $value ) {
			$value = (int) $value;
		}
		if ( ! is_int( $value ) || $value < self::MIN_QUALITY || $value > self::MAX_QUALITY ) {
			return null;
		}
		return $value;
	}
}
