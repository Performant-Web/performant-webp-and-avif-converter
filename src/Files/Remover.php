<?php
/**
 * Remover: deletes the converted copies we recorded (SPEC F6, §9 component 12, §13).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Files;

use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Store\Record;

/**
 * Only paths listed in an attachment's record are ever deleted, and only after they pass is_ours().
 */
final class Remover {

	public const JOB = 'remove';

	/**
	 * Hooks the removal that goes with a deleted attachment, and registers the job.
	 */
	public static function register(): void {
		add_action( 'delete_attachment', array( self::class, 'on_delete' ) );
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
	 * Core fires delete_attachment while the metadata still exists.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function on_delete( $id ): void {
		self::remove( (int) $id );
	}

	/**
	 * Removes the copies, the record and the skip reason of one attachment.
	 *
	 * @param int $id Attachment ID.
	 * @return int Files removed.
	 */
	public static function remove( int $id ): int {
		if ( null === Record::get( $id ) ) {
			return 0;
		}
		$count = self::remove_files( $id );
		Record::delete( $id );
		Record::clear_skip( $id );
		return $count;
	}

	/**
	 * Removes the recorded files only; the caller deals with the record.
	 *
	 * @param int  $id          Attachment ID.
	 * @param bool $from_record Also accept sources the record names, for sizes since dropped from the metadata.
	 * @return int Files removed.
	 */
	public static function remove_files( int $id, bool $from_record = false ): int {
		$count   = 0;
		$allowed = self::sources( $id, $from_record );
		foreach ( Record::copies( $id ) as $copies ) {
			foreach ( $copies as $path ) {
				if ( ! file_exists( $path ) ) {
					continue; // Already gone is not an error.
				}
				if ( ! self::is_ours( $path, $allowed ) ) {
					Events::failure( 'remove', 'Not deleted, not a copy of this image: ' . basename( $path ), array( 'object_id' => $id ) );
					continue;
				}
				wp_delete_file( $path );
				clearstatcache( true, $path ); // Else the check below can read a cached answer.
				if ( file_exists( $path ) ) {
					Events::failure( 'remove', 'Could not delete ' . basename( $path ), array( 'object_id' => $id ) );
				} else {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * Removes `<source>.webp` and `<source>.avif` next to the attachment's own sources when no record lists them,
	 * for example after a failed rebuild lost the record. Only for attachments with our meta: the same names next
	 * to other images may be another converter's.
	 *
	 * @param int $id Attachment ID.
	 * @return int Files removed.
	 */
	public static function remove_strays( int $id ): int {
		if ( null === Record::get( $id ) && null === Record::skipped( $id ) ) {
			return 0;
		}
		$count   = 0;
		$allowed = self::sources( $id, true );
		foreach ( $allowed as $source ) {
			foreach ( array( '.webp', '.avif' ) as $suffix ) {
				$path = $source . $suffix;
				if ( ! file_exists( $path ) || ! self::is_ours( $path, $allowed ) ) {
					continue;
				}
				wp_delete_file( $path );
				clearstatcache( true, $path );
				if ( file_exists( $path ) ) {
					Events::failure( 'remove', 'Could not delete ' . basename( $path ), array( 'object_id' => $id ) );
				} else {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * Starts the "Remove all" job.
	 *
	 * @return string The run id.
	 */
	public static function start_all(): string {
		return Jobs::start( self::JOB, array( 'total' => self::count() ) );
	}

	/**
	 * Handles the next attachment with a record or a skip reason.
	 *
	 * @param mixed                $cursor Last attachment ID handled, or null.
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
		self::remove( $id );
		Record::clear_skip( $id );
		return array(
			'cursor'   => $id,
			'done'     => 1,
			'skipped'  => 0,
			'finished' => false,
		);
	}

	/**
	 * Whether a path is a converted copy of one of the attachment's own sources, inside uploads (SPEC §13).
	 *
	 * @param string   $path    Absolute path.
	 * @param string[] $allowed Absolute paths of the attachment's source files.
	 */
	private static function is_ours( string $path, array $allowed ): bool {
		$real = realpath( $path );
		$base = realpath( (string) wp_get_upload_dir()['basedir'] );
		if ( false === $real || false === $base || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) ) {
			return false;
		}
		if ( ! preg_match( '/\.(webp|avif)$/', $real ) ) {
			return false;
		}
		$source = realpath( dirname( $real ) ) . '/' . substr( basename( $real ), 0, -5 );
		foreach ( $allowed as $candidate ) {
			$dir = realpath( dirname( $candidate ) );
			if ( false !== $dir && $dir . '/' . basename( $candidate ) === $source ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The attachment's own source files: original, full and sizes.
	 *
	 * @param int  $id          Attachment ID.
	 * @param bool $from_record Add the sources the record names.
	 * @return string[]
	 */
	private static function sources( int $id, bool $from_record ): array {
		$full = (string) get_attached_file( $id );
		if ( '' === $full ) {
			return array();
		}
		$dir   = dirname( $full );
		$files = array( basename( $full ) );
		$meta  = wp_get_attachment_metadata( $id );
		$meta  = is_array( $meta ) ? $meta : array();
		if ( ! empty( $meta['original_image'] ) ) {
			$files[] = (string) $meta['original_image'];
		}
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $data ) {
			if ( ! empty( $data['file'] ) ) {
				$files[] = (string) $data['file'];
			}
		}
		if ( $from_record ) {
			$record = Record::get( $id );
			foreach ( (array) ( $record['sizes'] ?? array() ) as $data ) {
				if ( ! empty( $data['file'] ) ) {
					$files[] = (string) $data['file'];
				}
			}
		}
		return array_map(
			static function ( $file ) use ( $dir ) {
				return $dir . '/' . basename( $file );
			},
			array_unique( $files )
		);
	}

	/**
	 * The next attachment ID above $after that has a record or a skip, or null.
	 *
	 * @param int $after Cursor.
	 */
	private static function next( int $after ): ?int {
		global $wpdb;
		// A live walk of the library; a cache would be wrong. The query is prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s) AND post_id > %d ORDER BY post_id ASC LIMIT 1",
				Record::META_RECORD,
				Record::META_SKIP,
				$after
			)
		);
		return null === $id ? null : (int) $id;
	}

	/**
	 * How many attachments the job covers.
	 */
	private static function count(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s)",
				Record::META_RECORD,
				Record::META_SKIP
			)
		);
	}
}
