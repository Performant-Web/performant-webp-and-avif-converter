<?php
/**
 * BulkRun: the "Convert all" job on the job runner (SPEC F3, §9 component 7, §10).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Batch;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;
use WP_Error;

/**
 * Converts the Media Library one attachment per call. Jobs saves the cursor after each call, so a killed
 * request resumes at the next ID and no attachment is converted twice.
 */
final class BulkRun {

	public const JOB = 'convert';

	/**
	 * Registers the job. Nothing runs until start() is called (SPEC §6.7).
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
	 * Starts a run, or returns the id of the one already running.
	 *
	 * @return string|WP_Error The run id, or perfconv_no_format when this server can make none of the chosen formats.
	 */
	public static function start() {
		if ( ! array_filter( Settings::formats(), array( Probe::class, 'can' ) ) ) {
			return new WP_Error(
				'perfconv_no_format',
				__( 'This server cannot make any of the chosen formats, so there is nothing to convert.', 'performant-webp-and-avif-converter' )
			);
		}
		return Jobs::start( self::JOB, array( 'total' => self::count() ) );
	}

	/**
	 * Handles the next attachment after the cursor.
	 *
	 * @param mixed                $cursor Last attachment ID handled, or null.
	 * @param array<string, mixed> $args   Job arguments (unused).
	 * @return array{cursor: int, done: int, skipped: int, finished: bool}
	 */
	public static function step( $cursor, $args = array() ): array {
		unset( $args );
		$after = (int) $cursor;
		$id    = self::next( $after );
		if ( null === $id ) {
			$status = Jobs::status( self::JOB );
			Events::record(
				'run',
				array(
					'code'    => 'done',
					'message' => sprintf( '%d converted, %d skipped', $status['done'], $status['skipped'] ),
				)
			);
			return array(
				'cursor'   => $after,
				'done'     => 0,
				'skipped'  => 0,
				'finished' => true,
			);
		}

		$counted = self::handle( $id );
		return array(
			'cursor'   => $id,
			'done'     => 'done' === $counted ? 1 : 0,
			'skipped'  => 'skipped' === $counted ? 1 : 0,
			'finished' => false,
		);
	}

	/**
	 * Converts one attachment unless it is already converted or its skip still holds.
	 *
	 * @param int $id Attachment ID.
	 * @return string done or skipped.
	 */
	private static function handle( int $id ): string {
		$action = self::eligible( $id );
		if ( 'already_converted' === $action ) {
			return 'done';
		}
		if ( 'skipped' === $action ) {
			return 'skipped';
		}
		$result = AttachmentConverter::convert( $id );
		return 'converted' === $result['status'] ? 'done' : 'skipped';
	}

	/**
	 * What a run does with one attachment: convert, already_converted, or skipped (its skip still holds).
	 * The step and the CLI dry run both use this, so they cannot disagree.
	 *
	 * @param int $id Attachment ID.
	 * @return string convert, already_converted or skipped.
	 */
	public static function eligible( int $id ): string {
		if ( null !== Record::get( $id ) ) {
			return 'already_converted';
		}
		$skip = Record::skipped( $id );
		if ( null !== $skip ) {
			$full  = (string) get_attached_file( $id );
			$bytes = is_file( $full ) ? (int) filesize( $full ) : 0;
			// A different size means the owner replaced the image, so it is tried again (F4).
			if ( (int) ( $skip['source_bytes'] ?? -1 ) === $bytes ) {
				return 'skipped';
			}
		}
		return 'convert';
	}

	/**
	 * The next attachment ID above $after, or null. Public for the CLI dry run, which walks the same order.
	 *
	 * @param int $after Cursor.
	 */
	public static function next( int $after ): ?int {
		global $wpdb;
		// A live walk of the library; a cache would be wrong. The query is prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status <> 'trash' AND post_mime_type IN ('image/jpeg','image/png','image/gif') AND ID > %d ORDER BY ID ASC LIMIT 1",
				$after
			)
		);
		return null === $id ? null : (int) $id;
	}

	/**
	 * How many attachments the run covers.
	 */
	private static function count(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status <> 'trash' AND post_mime_type IN ('image/jpeg','image/png','image/gif')"
		);
	}
}
