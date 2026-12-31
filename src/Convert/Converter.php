<?php
/**
 * Converter: one copy of one file in one format (SPEC §9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Convert;

/**
 * Opens the source read-only through WordPress's editor and writes `<source>.<format>` beside it.
 */
class Converter {

	/**
	 * Makes the copy.
	 *
	 * @param string $source  Absolute path of the source file.
	 * @param string $format  'webp' or 'avif'.
	 * @param int    $quality Quality, 1 to 100.
	 * @return array{file?: string, bytes?: int, skip?: string, detail?: string}
	 */
	public static function convert( string $source, string $format, int $quality ): array {
		if ( ! in_array( $format, array( 'webp', 'avif' ), true ) ) {
			return array(
				'skip'   => 'unsupported',
				'detail' => 'Unknown format.',
			);
		}

		$editor = wp_get_image_editor( $source );
		if ( is_wp_error( $editor ) ) {
			return array(
				'skip'   => 'error',
				'detail' => $editor->get_error_message(),
			);
		}

		$editor->maybe_exif_rotate();
		$editor->set_quality( $quality );
		// Core resets the quality to its own default when the output type differs from the source, inside save(),
		// so a quality set above is lost. The filter is what that reset reads (measured: SPEC §15.2).
		$keep_quality = static function () use ( $quality ) {
			return $quality;
		};
		add_filter( 'wp_editor_set_quality', $keep_quality, PHP_INT_MAX );

		// Always the source path plus the suffix, never built from request input (SPEC §13).
		// A file with that exact name can only be ours, so it is overwritten.
		$destination = $source . '.' . $format;
		$saved       = $editor->save( $destination, 'image/' . $format );
		remove_filter( 'wp_editor_set_quality', $keep_quality, PHP_INT_MAX );
		if ( is_wp_error( $saved ) ) {
			self::remove( $destination );
			return array(
				'skip'   => 'write_failed',
				'detail' => $saved->get_error_message(),
			);
		}

		$path = $saved['path'];
		clearstatcache( true, $path );
		if ( $path !== $destination ) {
			self::remove( $path );
		}
		if ( ! is_file( $destination ) ) {
			return array(
				'skip'   => 'write_failed',
				'detail' => 'The copy was not written.',
			);
		}

		return array(
			'file'  => basename( $destination ),
			'bytes' => (int) filesize( $destination ),
		);
	}

	/**
	 * Deletes a partial or stray file, if there is one.
	 *
	 * @param string $path Absolute path.
	 */
	private static function remove( string $path ): void {
		if ( is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}
}
