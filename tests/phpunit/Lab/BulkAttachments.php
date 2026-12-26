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
		$meta     = serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Raw meta value for a direct insert.
			array(
				'width'  => 1,
				'height' => 1,
				'file'   => $relative,
				'sizes'  => array(),
			)
		);

		$now = current_time( 'mysql' );
		$ids = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Test-only bulk insert; nothing from a request.
		for ( $offset = 0; $offset < $count; $offset += 500 ) {
			$rows = min( 500, $count - $offset );
			for ( $i = 0; $i < $rows; $i++ ) {
				$wpdb->insert(
					$wpdb->posts,
					array(
						'post_author'       => 0,
						'post_date'         => $now,
						'post_date_gmt'     => $now,
						'post_modified'     => $now,
						'post_modified_gmt' => $now,
						'post_title'        => 'bulk',
						'post_name'         => 'bulk-' . ( $offset + $i ),
						'post_status'       => 'inherit',
						'post_type'         => 'attachment',
						'post_mime_type'    => $mime,
						'guid'              => 'http://example.org/bulk-' . ( $offset + $i ),
					)
				);
				$id    = (int) $wpdb->insert_id;
				$ids[] = $id;
				$wpdb->query(
					$wpdb->prepare(
						"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES (%d, '_wp_attached_file', %s), (%d, '_wp_attachment_metadata', %s)",
						$id,
						$relative,
						$id,
						$meta
					)
				);
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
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
