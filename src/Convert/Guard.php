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
		if ( 'image/png' === $mime ) {
			return self::png_animated( $path );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, bounded read.
		$head = file_get_contents( $path, false, null, 0, self::SCAN_LIMIT );
		if ( false === $head ) {
			return false;
		}
		return 0 === strpos( $head, 'RIFF' ) && 'WEBP' === substr( $head, 8, 4 ) && false !== strpos( $head, 'ANIM' );
	}

	/**
	 * Counts GIF image descriptors by walking the blocks, stopping at the second.
	 *
	 * @param string $path Absolute path.
	 */
	private static function gif_frames( string $path ): int {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- Streams the file in place; nothing is decoded and memory stays flat.
		$handle = fopen( $path, 'rb' );
		if ( false === $handle ) {
			return 0;
		}
		$frames = 0;
		$header = fread( $handle, 13 );
		if ( is_string( $header ) && 13 === strlen( $header ) && 0 === strpos( $header, 'GIF' ) ) {
			fseek( $handle, self::table_size( ord( $header[10] ) ), SEEK_CUR );
			while ( $frames < 2 ) {
				$type = fread( $handle, 1 );
				if ( ',' === $type ) {
					++$frames;
					$descriptor = fread( $handle, 9 );
					if ( ! is_string( $descriptor ) || 9 !== strlen( $descriptor ) ) {
						break;
					}
					fseek( $handle, self::table_size( ord( $descriptor[8] ) ) + 1, SEEK_CUR ); // Colour table, LZW code size.
				} elseif ( '!' === $type ) {
					fread( $handle, 1 ); // Extension label.
				} else {
					break; // Trailer, end of file, or a byte that is not a block.
				}
				self::skip_sub_blocks( $handle );
			}
		}
		fclose( $handle );
		// phpcs:enable WordPress.WP.AlternativeFunctions
		return $frames;
	}

	/**
	 * Whether a PNG has an acTL chunk before its first IDAT. Walks the chunk headers and seeks past
	 * each chunk's data, so a large chunk before acTL cannot hide the animation.
	 *
	 * @param string $path Absolute path.
	 */
	private static function png_animated( string $path ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- Streams the file in place; nothing is decoded and memory stays flat.
		$handle   = fopen( $path, 'rb' );
		$animated = false;
		if ( false !== $handle && "\x89PNG\r\n\x1a\n" === fread( $handle, 8 ) ) {
			while ( true ) {
				$chunk = fread( $handle, 8 );
				if ( ! is_string( $chunk ) || 8 !== strlen( $chunk ) ) {
					break;
				}
				$head = unpack( 'Nlength/a4type', $chunk );
				if ( false === $head ) {
					break;
				}
				if ( 'acTL' === $head['type'] ) {
					$animated = true;
					break;
				}
				if ( 'IDAT' === $head['type'] ) {
					break;
				}
				fseek( $handle, $head['length'] + 4, SEEK_CUR ); // Chunk data, then its CRC.
			}
		}
		if ( false !== $handle ) {
			fclose( $handle );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
		return $animated;
	}

	/**
	 * Skips GIF sub-blocks up to and including the zero-length terminator.
	 *
	 * @param resource $handle An open file handle.
	 */
	private static function skip_sub_blocks( $handle ): void {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- Streams the file in place; see gif_frames().
		while ( true ) {
			$size = fread( $handle, 1 );
			if ( ! is_string( $size ) || '' === $size || "\x00" === $size ) {
				break;
			}
			fseek( $handle, ord( $size ), SEEK_CUR );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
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
	 * Free memory in bytes after raising the image limit, or null when the server has no limit.
	 */
	private static function free_memory(): ?int {
		$current = self::to_bytes( (string) ini_get( 'memory_limit' ) );
		$max     = defined( 'WP_MAX_MEMORY_LIMIT' ) ? (string) constant( 'WP_MAX_MEMORY_LIMIT' ) : '256M';
		/** This filter is documented in wp-includes/functions.php (wp_raise_memory_limit). */
		$image = self::to_bytes( (string) apply_filters( 'image_memory_limit', $max ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, read as wp_raise_memory_limit() reads it.
		wp_raise_memory_limit( 'image' );
		$limit = self::bounded_limit( $current, $image );
		return null === $limit ? null : $limit - memory_get_usage();
	}

	/**
	 * The limit the guard measures against, in bytes, or null when there is none.
	 *
	 * Either limit at -1 (unlimited) does not count while the other is finite: a raise to unlimited
	 * (WP_MAX_MEMORY_LIMIT at -1, as on PHP CLI), or a limit left unlimited by an earlier raise in
	 * the same request, is not memory the server has. An image too big for the finite one is
	 * skipped, not decoded (SPEC §7).
	 *
	 * @param int $current The memory_limit now, in bytes; -1 for none.
	 * @param int $image   The limit WordPress grants for images, in bytes; -1 for none.
	 */
	public static function bounded_limit( int $current, int $image ): ?int {
		$limit = max( $current, $image ); // -1 loses to any finite limit.
		return $limit < 0 ? null : $limit;
	}

	/**
	 * A memory limit in bytes; -1 when there is none.
	 *
	 * @param string $limit A memory_limit value, such as "128M" or "-1".
	 */
	private static function to_bytes( string $limit ): int {
		$limit = trim( $limit );
		return ( '' === $limit || '-1' === $limit ) ? -1 : (int) wp_convert_hr_to_bytes( $limit );
	}
}
