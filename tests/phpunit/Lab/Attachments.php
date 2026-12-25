<?php
/**
 * The lab: turns a fixture image into a real attachment, and hashes what it made.
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests\Lab;

/**
 * Helpers every conversion test uses (SPEC §12).
 */
class Attachments {

	/**
	 * Absolute path of a fixture image.
	 *
	 * @param string $fixture File name inside tests/fixtures/images/.
	 */
	public static function fixture_path( string $fixture ): string {
		return dirname( __DIR__, 2 ) . '/fixtures/images/' . $fixture;
	}

	/**
	 * Copies a fixture into the uploads folder and builds the attachment with WordPress's sizes.
	 *
	 * @param string $fixture File name inside tests/fixtures/images/.
	 * @return int The attachment ID.
	 * @throws \RuntimeException When the copy or the insert fails.
	 */
	public static function create( string $fixture ): int {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$source = self::fixture_path( $fixture );
		$upload = wp_upload_dir();
		wp_mkdir_p( $upload['path'] );
		$name = wp_unique_filename( $upload['path'], sanitize_file_name( $fixture ) );
		$dest = $upload['path'] . '/' . $name;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- A local fixture into uploads.
		if ( ! copy( $source, $dest ) ) {
			throw new \RuntimeException( 'Could not copy the fixture ' . $fixture ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$type = wp_check_filetype( $name );
		$id   = wp_insert_attachment(
			array(
				'post_mime_type' => $type['type'],
				'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
				'post_status'    => 'inherit',
			),
			$dest
		);
		if ( ! $id || is_wp_error( $id ) ) {
			throw new \RuntimeException( 'Could not insert the attachment for ' . $fixture ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $dest ) );
		return (int) $id;
	}

	/**
	 * Size key to absolute path: `original`, `full`, then each size name.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string,string>
	 */
	public static function sources( int $id ): array {
		$full = (string) get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );
		$out  = array();

		$original = $full;
		if ( is_array( $meta ) && ! empty( $meta['original_image'] ) ) {
			$original = path_join( dirname( $full ), $meta['original_image'] );
		}
		$out['original'] = $original;
		$out['full']     = $full;

		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size => $data ) {
				$out[ $size ] = path_join( dirname( $full ), $data['file'] );
			}
		}
		return $out;
	}

	/**
	 * Hash of every source file, plus `meta`: the hash of the serialised attachment metadata.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string,string>
	 */
	public static function hashes( int $id ): array {
		$out = array();
		foreach ( self::sources( $id ) as $key => $path ) {
			$out[ $key ] = (string) sha1_file( $path );
		}
		$out['meta'] = sha1( serialize( get_post_meta( $id, '_wp_attachment_metadata', true ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Only a fingerprint.
		return $out;
	}

	/**
	 * Every `<source>.webp` and `<source>.avif` file that exists next to a source, sorted by path.
	 *
	 * Built from this attachment's own sources, so files of other attachments never show up.
	 *
	 * @param int $id Attachment ID.
	 * @return string[]
	 */
	public static function copies( int $id ): array {
		$found = array();
		foreach ( self::sources( $id ) as $path ) {
			foreach ( array( '.webp', '.avif' ) as $suffix ) {
				if ( file_exists( $path . $suffix ) ) {
					$found[] = $path . $suffix;
				}
			}
		}
		$found = array_values( array_unique( $found ) );
		sort( $found );
		return $found;
	}
}
