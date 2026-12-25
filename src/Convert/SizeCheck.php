<?php
/**
 * SizeCheck: keeps a copy only if it is smaller than its source (SPEC §6.2).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Convert;

/**
 * Deletes copies that do not save bytes.
 */
class SizeCheck {

	/**
	 * Whether the copy was kept. A copy as large as, or larger than, the source is deleted.
	 *
	 * @param string $source Absolute path of the source file.
	 * @param string $copy   Absolute path of the converted copy.
	 */
	public static function keep( string $source, string $copy ): bool {
		clearstatcache();
		if ( ! is_file( $copy ) ) {
			return false;
		}
		$source_bytes = is_file( $source ) ? (int) filesize( $source ) : 0;
		if ( (int) filesize( $copy ) >= $source_bytes ) {
			wp_delete_file( $copy );
			return false;
		}
		return true;
	}
}
