<?php
/**
 * The lab: thousands of image attachments that share one file, for large-library tests.
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests\Lab;

/**
 * Inserts attachment rows directly, without regenerating sizes, so 10,000 build in seconds (SPEC §12).
 */
class BulkAttachments {

	/**
	 * Inserts N image attachments whose file and metadata point at one fixture copy in uploads.
	 *
	 * @param int    $count   How many attachments.
	 * @param string $fixture File name inside tests/fixtures/images/.
	 * @return int[] Their IDs, ascending.
	 */
	public static function insert( int $count, string $fixture = 'one-pixel.png' ): array {
		global $wpdb;

		$upload = wp_upload_dir();
		wp_mkdir_p( $upload['path'] );
		$name = wp_unique_filename( $upload['path'], 'bulk-' . sanitize_file_name( $fixture ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- A local fixture into uploads.
		copy( Attachments::fixture_path( $fixture ), $upload['path'] . '/' . $name );

		$relative = ltrim( $upload['subdir'], '/' ) . '/' . $name;
		$mime     = wp_check_filetype( $name )['type'];
		$meta     = array(
			'width'  => 1,
			'height' => 1,
			'file'   => $relative,
			'sizes'  => array(),
		);

		$now   = current_time( 'mysql' );
		$batch = uniqid( 'bulk-', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- Test-only bulk insert; every value is prepared.
		for ( $offset = 0; $offset < $count; $offset += 500 ) {
			$rows = array();
			$end  = min( $count, $offset + 500 );
			for ( $i = $offset; $i < $end; $i++ ) {
				$rows[] = $wpdb->prepare( "(0, %s, %s, %s, %s, 'bulk', %s, 'inherit', 'attachment', %s, %s, '', '', '', '', '')", $now, $now, $now, $now, 'bulk-' . $i, $mime, 'http://example.org/' . $batch . '/' . $i );
			}
			$wpdb->query( "INSERT INTO {$wpdb->posts} (post_author, post_date, post_date_gmt, post_modified, post_modified_gmt, post_title, post_name, post_status, post_type, post_mime_type, guid, post_content, post_excerpt, to_ping, pinged, post_content_filtered) VALUES " . implode( ',', $rows ) );
		}
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE guid LIKE %s ORDER BY ID", 'http://example.org/' . $wpdb->esc_like( $batch ) . '/%' ) ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		self::add_meta( $ids, '_wp_attached_file', $relative );
		self::add_meta( $ids, '_wp_attachment_metadata', $meta );
		return $ids;
	}

	/**
	 * Adds a meta row straight to the table.
	 *
	 * @param int[]  $ids   Attachment IDs.
	 * @param string $key   Meta key.
	 * @param mixed  $value Meta value (serialised when not a string).
	 */
	public static function add_meta( array $ids, string $key, $value ): void {
		global $wpdb;
		$value = maybe_serialize( $value );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Test-only bulk insert.
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $id ) {
				$values[] = $wpdb->prepare( '(%d, %s, %s)', $id, $key, $value );
			}
			$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}
}
