<?php
/**
 * A lab image editor that fails the way a full disk does.
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests\Lab;

use WP_Error;
use WP_Image_Editor_GD;

/**
 * Writes half of the destination file, then reports a save error. Use it through core's `wp_image_editors` filter.
 */
class FailingEditor extends WP_Image_Editor_GD {

	/**
	 * Saves half the file and fails.
	 *
	 * @param string|null $filename  Destination path.
	 * @param string|null $mime_type Mime type.
	 * @return WP_Error Always.
	 */
	public function save( $filename = null, $mime_type = null ) {
		unset( $mime_type );
		if ( is_string( $filename ) && '' !== $filename ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Simulates a half-written file.
			file_put_contents( $filename, str_repeat( 'x', 512 ) );
		}
		return new WP_Error( 'image_save_error', 'No space left on device.' );
	}
}
