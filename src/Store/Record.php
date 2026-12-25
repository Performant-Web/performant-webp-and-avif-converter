<?php
/**
 * The per-attachment record of copies made and the reason an attachment was skipped (SPEC §9, component 9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Store;

/**
 * Reads and writes post meta on an attachment. Only basenames are stored; the directory is always taken from the
 * attachment's own file, so a moved site still resolves its copies.
 */
final class Record {

	const META_RECORD = '_perfconv_record';
	const META_SKIP   = '_perfconv_skip';

	/**
	 * Every reason an attachment can be skipped. Anything else is stored as 'error'.
	 *
	 * @var string[]
	 */
	const REASONS = array(
		'animated',
		'not_smaller',
		'too_large',
		'unsupported',
		'colour_profile',
		'missing_file',
		'write_failed',
		'error',
	);

	/**
	 * The record for an attachment, or null when it has none.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		$record = get_post_meta( $id, self::META_RECORD, true );
		return is_array( $record ) ? $record : null;
	}

	/**
	 * Stores the record for an attachment, replacing any earlier one.
	 *
	 * @param int                  $id     Attachment ID.
	 * @param array<string, mixed> $record The record (see SPEC §9 for its shape).
	 */
	public static function save( int $id, array $record ): void {
		update_post_meta( $id, self::META_RECORD, $record );
	}

	/**
	 * Removes the record. The files on disk are the remover's job (Files\Remover), not this class's.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function delete( int $id ): void {
		if ( $id < 1 ) {
			return;
		}
		delete_post_meta( $id, self::META_RECORD );
	}

	/**
	 * Records why an attachment was skipped. An unknown reason is stored as 'error' so the log never holds a code
	 * nobody can read.
	 *
	 * @param int    $id     Attachment ID.
	 * @param string $reason One of REASONS.
	 * @param string $detail Optional human-readable detail.
	 */
	public static function skip( int $id, string $reason, string $detail = '' ): void {
		if ( ! in_array( $reason, self::REASONS, true ) ) {
			$reason = 'error';
		}

		// The full-size file's size now, so a later check can tell whether the file was replaced.
		$full  = (string) get_attached_file( $id );
		$bytes = is_file( $full ) ? (int) filesize( $full ) : 0;

		update_post_meta(
			$id,
			self::META_SKIP,
			array(
				'reason'       => $reason,
				'detail'       => $detail,
				'time'         => time(),
				'source_bytes' => $bytes,
			)
		);
	}

	/**
	 * The skip reason for an attachment, or null when it was not skipped.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string, mixed>|null
	 */
	public static function skipped( int $id ): ?array {
		$skip = get_post_meta( $id, self::META_SKIP, true );
		return is_array( $skip ) ? $skip : null;
	}

	/**
	 * Clears the skip reason, so the attachment is tried again.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function clear_skip( int $id ): void {
		if ( $id < 1 ) {
			return;
		}
		delete_post_meta( $id, self::META_SKIP );
	}

	/**
	 * Every recorded copy as absolute paths: size key, then format, then path. Empty when nothing was recorded.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string, array<string, string>>
	 */
	public static function copies( int $id ): array {
		$record = self::get( $id );
		if ( null === $record || ! isset( $record['sizes'] ) || ! is_array( $record['sizes'] ) ) {
			return array();
		}

		$dir   = dirname( (string) get_attached_file( $id ) );
		$paths = array();
		foreach ( $record['sizes'] as $size => $data ) {
			foreach ( (array) ( $data['copies'] ?? array() ) as $format => $copy ) {
				if ( ! empty( $copy['file'] ) ) {
					$paths[ $size ][ $format ] = $dir . '/' . basename( (string) $copy['file'] );
				}
			}
		}
		return $paths;
	}
}
