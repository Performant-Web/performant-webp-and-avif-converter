<?php
/**
 * Checker: drops recorded copies whose file is gone, in resumable steps (SPEC F8, §9 component 13, §13).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Files;

use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Store\Record;

/**
 * Edits records only. It never deletes or writes a file: a record that names a missing copy is trimmed, so the
 * page serves the original again (SPEC §6.5).
 */
final class Checker {

	public const JOB = 'check';

	/**
	 * Registers the "Check converted files" job.
	 */
	public static function register(): void {
		Jobs::register(
			self::JOB,
			array(
				'batch'      => 50,
				'time_limit' => 20,
				'callback'   => array( self::class, 'step' ),
			)
		);
	}

	/**
	 * Starts the job. Its total is the number of attachments with a record.
	 *
	 * @return string The run id.
	 */
	public static function start(): string {
		return Jobs::start( self::JOB, array( 'total' => self::count() ) );
	}

	/**
	 * Checks the next attachment with a record. Returns done 1 when nothing was missing, skipped 1 when a copy was dropped.
	 *
	 * @param mixed                $cursor Last attachment ID checked, or null.
	 * @param array<string, mixed> $args   Unused.
	 * @return array{cursor: int, done: int, skipped: int, finished: bool}
	 */
	public static function step( $cursor, $args = array() ): array {
		unset( $args );
		$after = (int) $cursor;
		$id    = self::next( $after );
		if ( null === $id ) {
			return array(
				'cursor'   => $after,
				'done'     => 0,
				'skipped'  => 0,
				'finished' => true,
			);
		}
		if ( self::lacks_source( $id ) ) {
			return array(
				'cursor'   => $id,
				'done'     => 0,
				'skipped'  => 1,
				'finished' => false,
			);
		}
		$missing = self::drop_missing( $id );
		return array(
			'cursor'   => $id,
			'done'     => 0 === $missing ? 1 : 0,
			'skipped'  => $missing > 0 ? 1 : 0,
			'finished' => false,
		);
	}

	/**
	 * Whether the attachment has no original path. Copies live beside the original, so without it nothing can be judged
	 * missing; the record is left alone and the failure is logged (SPEC §6.9).
	 *
	 * @param int $id Attachment ID.
	 */
	private static function lacks_source( int $id ): bool {
		if ( '' !== (string) get_attached_file( $id ) ) {
			return false;
		}
		Events::failure(
			'check',
			'No file path for this attachment, so its copies could not be checked.',
			array(
				'code'      => 'no_source',
				'object_id' => $id,
			)
		);
		return true;
	}

	/**
	 * Removes from the record every copy whose file is gone. Deletes the record when no copy is left.
	 *
	 * @param int $id Attachment ID.
	 * @return int Copies dropped.
	 */
	private static function drop_missing( int $id ): int {
		$record = Record::get( $id );
		if ( null === $record ) {
			return 0;
		}
		$missing = 0;
		foreach ( Record::copies( $id ) as $size => $formats ) {
			foreach ( $formats as $format => $path ) {
				if ( ! is_file( $path ) ) {
					unset( $record['sizes'][ $size ]['copies'][ $format ] );
					++$missing;
				}
			}
		}
		if ( 0 === $missing ) {
			return 0;
		}
		Events::record(
			'check',
			array(
				'code'      => 'missing_copy',
				'object_id' => $id,
				'message'   => sprintf( '%d missing copies dropped', $missing ),
			)
		);
		if ( self::has_copies( $record ) ) {
			Record::save( $id, $record );
		} else {
			Record::delete( $id );
		}
		return $missing;
	}

	/**
	 * Whether a record still names at least one copy.
	 *
	 * @param array<string, mixed> $record The record.
	 */
	private static function has_copies( array $record ): bool {
		foreach ( (array) ( $record['sizes'] ?? array() ) as $data ) {
			if ( ! empty( $data['copies'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The next attachment ID above $after that has a record, or null.
	 *
	 * @param int $after Cursor.
	 */
	private static function next( int $after ): ?int {
		global $wpdb;
		// A live walk of the library; a cache would be wrong. The query is prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id > %d ORDER BY post_id ASC LIMIT 1",
				Record::META_RECORD,
				$after
			)
		);
		return null === $id ? null : (int) $id;
	}

	/**
	 * How many attachments have a record.
	 */
	private static function count(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				Record::META_RECORD
			)
		);
	}
}
