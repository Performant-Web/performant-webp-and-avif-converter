<?php
/**
 * Guard: decides, before any decode, whether a source file may be converted (SPEC §6, §7, §9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Convert;

/**
 * Reads headers and bytes only. It never decodes pixels.
 */
class Guard {

	/**
	 * Decoded size is about width × height × 4 × FACTOR. Measured on PHP 8 (SPEC §15.3): GD, the
	 * decoder that counts against memory_limit, peaked at 1.35 to 2.18 times width × height × 4 for
	 * 12 MP and 40 MP JPEGs (Imagick allocates natively, outside memory_limit).
	 */
	const FACTOR = 2.5;

	/**
	 * How many bytes of a PNG or WebP to scan for animation chunks.
	 */
	const SCAN_LIMIT = 1048576;

	/**
	 * Mime types we convert.
	 *
	 * @param string $mime Mime type.
	 */
	public static function is_candidate( string $mime ): bool {
		return in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif' ), true );
	}

	/**
	 * The reason a file may not be converted, or null when it may.
	 *
	 * @param string   $path Absolute path of the source file.
	 * @param string   $mime Its mime type.
	 * @param int|null $free Free memory in bytes, for tests. Null reads the server.
	 * @return string|null A Record::REASONS code.
	 */
	public static function check( string $path, string $mime, ?int $free = null ): ?string {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return 'missing_file';
		}
		if ( ! self::is_candidate( $mime ) ) {
			return 'unsupported';
		}
		if ( self::is_animated( $path, $mime ) ) {
			return 'animated';
		}
		$size = wp_getimagesize( $path );
		if ( ! is_array( $size ) ) {
			return 'unsupported';
		}
		if ( 'image/jpeg' === $mime && isset( $size['channels'] ) && 4 === (int) $size['channels'] ) {
			return 'colour_profile';
		}
		$estimate = (float) $size[0] * (float) $size[1] * 4 * self::FACTOR;
		$free     = $free ?? self::free_memory();
		if ( null !== $free && $estimate > $free / 2 ) {
			return 'too_large';
		}
		return null;
	}

	/**
	 * Whether the file has more than one frame, read from the bytes.
	 *
	 * @param string $path Absolute path.
	 * @param string $mime Mime type.
	 */
	public static function is_animated( string $path, string $mime ): bool {
		if ( 'image/gif' === $mime ) {
			return self::gif_frames( $path ) > 1;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, bounded read.
		$head = file_get_contents( $path, false, null, 0, self::SCAN_LIMIT );
		if ( false === $head ) {
			return false;
		}
		if ( 'image/png' === $mime ) {
			$actl = strpos( $head, 'acTL' );
			$idat = strpos( $head, 'IDAT' );
			return false !== $actl && ( false === $idat || $actl < $idat );
		}
		return 0 === strpos( $head, 'RIFF' ) && 'WEBP' === substr( $head, 8, 4 ) && false !== strpos( $head, 'ANIM' );
	}

	/**
	 * Counts GIF image descriptors by walking the blocks, stopping at the second.
	 *
	 * @param string $path Absolute path.
	 */
	private static function gif_frames( string $path ): int {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, bounded read.
		$data = file_get_contents( $path, false, null, 0, self::SCAN_LIMIT );
		if ( false === $data || strlen( $data ) < 13 || 0 !== strpos( $data, 'GIF' ) ) {
			return 0;
		}
		$len    = strlen( $data );
		$pos    = 13 + self::table_size( ord( $data[10] ) );
		$frames = 0;
		while ( $frames < 2 && $pos < $len ) {
			$type = $data[ $pos++ ];
			if ( ',' === $type ) {
				++$frames;
				if ( $pos + 9 > $len ) {
					break;
				}
				$pos += 9 + self::table_size( ord( $data[ $pos + 8 ] ) ) + 1; // Descriptor, colour table, LZW code size.
			} elseif ( '!' === $type ) {
				++$pos; // Extension label.
			} else {
				break;
			}
			while ( $pos < $len && 0 !== ord( $data[ $pos ] ) ) { // Sub-blocks.
				$pos += ord( $data[ $pos ] ) + 1;
			}
			++$pos;
		}
		return $frames;
	}

	/**
	 * Byte size of a GIF colour table from its flags byte.
	 *
	 * @param int $flags Packed flags.
	 */
	private static function table_size( int $flags ): int {
		return ( $flags & 0x80 ) ? 3 * ( 1 << ( ( $flags & 7 ) + 1 ) ) : 0;
	}

	/**
	 * Free memory in bytes after raising the image limit, or null when unlimited.
	 */
	private static function free_memory(): ?int {
		wp_raise_memory_limit( 'image' );
		$limit = (string) ini_get( 'memory_limit' );
		if ( '' === $limit || '-1' === $limit ) {
			return null;
		}
		return (int) wp_convert_hr_to_bytes( $limit ) - memory_get_usage();
	}
}
