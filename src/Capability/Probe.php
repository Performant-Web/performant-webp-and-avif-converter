<?php
/**
 * The run-time test of what this server can encode (SPEC F1, §7 "Run-time test", §9 component 1).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Capability;

/**
 * Encodes a tiny built-in image in each format and stores the outcome for a day. Never call this on a front-end
 * page load; only our screen, REST, CLI and the converters use it.
 */
final class Probe {

	const TRANSIENT = 'perfconv_probe';

	/**
	 * Format name => mime type.
	 *
	 * @var array<string, string>
	 */
	const FORMATS = array(
		'webp' => 'image/webp',
		'avif' => 'image/avif',
	);

	/**
	 * The stored result, or a new test when there is none or $fresh is set.
	 *
	 * @param bool $fresh Test again even when a result is stored.
	 * @return array<string, mixed>
	 */
	public static function result( bool $fresh = false ): array {
		if ( ! $fresh ) {
			$stored = get_transient( self::TRANSIENT );
			if ( is_array( $stored ) && isset( $stored['webp'], $stored['avif'] ) ) {
				return $stored;
			}
		}
		$result = self::test();
		set_transient( self::TRANSIENT, $result, DAY_IN_SECONDS );
		return $result;
	}

	/**
	 * Whether this server can make a format ('webp' or 'avif').
	 *
	 * @param string $format Format name.
	 */
	public static function can( string $format ): bool {
		$result = self::result();
		return ! empty( $result[ $format ] );
	}

	/**
	 * The plain sentence saying what this server can make.
	 *
	 * @param array<string, mixed> $result A result from result().
	 */
	public static function sentence( array $result ): string {
		$webp = ! empty( $result['webp'] );
		$avif = ! empty( $result['avif'] );
		if ( $webp && $avif ) {
			return __( 'This server can make WebP and AVIF.', 'performant-webp-and-avif-converter' );
		}
		if ( $webp ) {
			return __( 'This server can make WebP. It cannot make AVIF.', 'performant-webp-and-avif-converter' );
		}
		if ( $avif ) {
			return __( 'This server can make AVIF. It cannot make WebP.', 'performant-webp-and-avif-converter' );
		}
		return __( 'This server cannot make WebP or AVIF.', 'performant-webp-and-avif-converter' );
	}

	/**
	 * Runs the test encodes.
	 *
	 * @return array<string, mixed>
	 */
	private static function test(): array {
		$result = array(
			'webp'      => false,
			'avif'      => false,
			'editor'    => '',
			'library'   => '',
			'causes'    => array(),
			'tested_at' => time(),
		);
		foreach ( self::FORMATS as $format => $mime ) {
			$cause = self::try_format( $mime, $result );
			if ( '' === $cause ) {
				$result[ $format ] = true;
			} else {
				$result['causes'][ $format ] = $cause;
			}
		}
		return $result;
	}

	/**
	 * Encodes the built-in image in one format.
	 *
	 * @param string               $mime   Mime type.
	 * @param array<string, mixed> $result Result being built; editor and library are filled in.
	 * @return string Empty when it worked, else the cause.
	 */
	private static function try_format( string $mime, array &$result ): string {
		if ( ! wp_image_editor_supports( array( 'mime_type' => $mime ) ) ) {
			return __( 'No image library on this server can encode this format.', 'performant-webp-and-avif-converter' );
		}
		$editor = wp_get_image_editor( PERFCONV_DIR . '/assets/probe.png' );
		if ( is_wp_error( $editor ) ) {
			return $editor->get_error_message();
		}
		$result['editor']  = get_class( $editor );
		$result['library'] = self::library( $editor );

		// wp_tempnam() lives in an admin include that a REST or cron request has not loaded.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$target = wp_tempnam( 'perfconv-probe' );
		if ( '' === $target ) {
			return __( 'No temporary file could be created.', 'performant-webp-and-avif-converter' );
		}
		$dest = $target . '.' . ( 'image/webp' === $mime ? 'webp' : 'avif' );
		try {
			$saved = $editor->save( $dest, $mime );
			if ( is_wp_error( $saved ) ) {
				return $saved->get_error_message();
			}
			$path = ! empty( $saved['path'] ) ? $saved['path'] : $dest;
			$size = is_file( $path ) ? (int) filesize( $path ) : 0;
			if ( $size <= 0 ) {
				return __( 'The test encode wrote no file.', 'performant-webp-and-avif-converter' );
			}
			$info = wp_getimagesize( $path );
			if ( ! is_array( $info ) || $info['mime'] !== $mime ) {
				return __( 'The test encode did not produce this format.', 'performant-webp-and-avif-converter' );
			}
			return '';
		} catch ( \Throwable $e ) {
			return $e->getMessage();
		} finally {
			wp_delete_file( $target );
			wp_delete_file( $dest );
			if ( isset( $path ) && $path !== $dest ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Name and version of the library behind an editor.
	 *
	 * @param object $editor An image editor.
	 */
	private static function library( $editor ): string {
		if ( $editor instanceof \WP_Image_Editor_Imagick && class_exists( '\Imagick' ) ) {
			$version = \Imagick::getVersion();
			return 'Imagick ' . $version['versionString'];
		}
		if ( $editor instanceof \WP_Image_Editor_GD && function_exists( 'gd_info' ) ) {
			$info = gd_info();
			return 'GD ' . ( $info['GD Version'] ?? '' );
		}
		return get_class( $editor );
	}
}
