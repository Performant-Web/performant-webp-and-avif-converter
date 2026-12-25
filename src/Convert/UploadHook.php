<?php
/**
 * UploadHook: converts each new image once WordPress has made its sizes (SPEC F2, §9 component 6).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Convert;

use Performant\ImageConversion\Settings;

/**
 * Runs on the metadata filter, which fires after core has made the sizes, so the conversion sees every size.
 * It never changes the metadata it is given.
 */
final class UploadHook {

	/**
	 * Registers the filter. Adds nothing to a page load beyond this call: the option is read only when the filter fires.
	 */
	public static function register(): void {
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'on_metadata' ), 20, 3 );
	}

	/**
	 * Converts the attachment when on_upload is on, then returns the metadata untouched.
	 *
	 * Runs for both 'create' and 'update', so a regenerate-thumbnails run rebuilds the copies too.
	 *
	 * @param mixed  $metadata Attachment metadata from core.
	 * @param int    $id       Attachment ID.
	 * @param string $context  'create' or 'update'. Both convert, so it is not read.
	 * @return mixed The metadata, unchanged.
	 */
	public static function on_metadata( $metadata, $id, $context ) {
		unset( $context ); // Both contexts convert; the argument is declared because the filter passes it.

		if ( ! empty( Settings::get()['on_upload'] ) ) {
			AttachmentConverter::convert( (int) $id, is_array( $metadata ) ? $metadata : null );
		}
		return $metadata;
	}
}
