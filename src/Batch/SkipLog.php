<?php
/**
 * SkipLog: every skip, in the event log and on the attachment, and the skipped list for the screen (SPEC §9, component 8).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Batch;

use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Store\Record;

/**
 * Writes a skip to both places and reads the skipped list back. The words here are the ones in the readme FAQ.
 */
final class SkipLog {

	public const LEARN_MORE = 'https://performantweb.com/guides/performant-webp-and-avif-converter/';

	private const MAX_PER_PAGE = 100;

	/**
	 * Records a skip on the attachment and in the event history.
	 *
	 * @param int    $id     Attachment ID.
	 * @param string $reason One of Record::REASONS; anything else is stored as 'error'.
	 * @param string $detail Optional detail.
	 */
	public static function record( int $id, string $reason, string $detail = '' ): void {
		if ( ! in_array( $reason, Record::REASONS, true ) ) {
			$reason = 'error';
		}
		Record::skip( $id, $reason, $detail );

		$text    = self::text( $reason );
		$message = $text['label'] . ( 'error' === $reason && '' !== $detail ? ' ' . $detail : '' );
		Events::failure(
			'skip',
			$message,
			array(
				'code'      => $reason,
				'object_id' => $id,
			)
		);
	}

	/**
	 * The plain words for a reason.
	 *
	 * @param string $reason Reason code.
	 * @return array{label: string, fix: string}
	 */
	public static function text( string $reason ): array {
		$words = array(
			'animated'       => array(
				__( 'Animated image. A copy would keep only the first frame.', 'performant-webp-and-avif-converter' ),
				__( 'None needed. The original is served.', 'performant-webp-and-avif-converter' ),
			),
			'not_smaller'    => array(
				__( 'The copy was not smaller than the original, so it was not kept.', 'performant-webp-and-avif-converter' ),
				__( 'None needed. The original is already small.', 'performant-webp-and-avif-converter' ),
			),
			'too_large'      => array(
				__( "Too large for this server's memory.", 'performant-webp-and-avif-converter' ),
				__( "Ask your host to raise PHP's memory_limit, or upload a smaller image.", 'performant-webp-and-avif-converter' ),
			),
			'colour_profile' => array(
				__( 'CMYK colour profile. A copy could show the wrong colours.', 'performant-webp-and-avif-converter' ),
				__( 'Save the image as RGB and replace it.', 'performant-webp-and-avif-converter' ),
			),
			'unsupported'    => array(
				__( "This image can't be converted on this server.", 'performant-webp-and-avif-converter' ),
				'',
			),
			'missing_file'   => array(
				__( 'The image file is missing from the uploads folder.', 'performant-webp-and-avif-converter' ),
				__( 'Upload the image again.', 'performant-webp-and-avif-converter' ),
			),
			'write_failed'   => array(
				__( 'The copy could not be saved in the uploads folder.', 'performant-webp-and-avif-converter' ),
				__( 'Check that the uploads folder is writable and the disk has space.', 'performant-webp-and-avif-converter' ),
			),
			'error'          => array(
				__( 'Conversion failed.', 'performant-webp-and-avif-converter' ),
				__( 'Copy the diagnostics from this screen and paste them in the support forum.', 'performant-webp-and-avif-converter' ),
			),
		);
		$pair  = $words[ $reason ] ?? $words['error'];
		return array(
			'label' => $pair[0],
			'fix'   => $pair[1],
		);
	}

	/**
	 * Number of skipped attachments per reason, from one query.
	 *
	 * @return array<string, int>
	 */
	public static function counts(): array {
		$counts = array();
		foreach ( self::skips() as $skip ) {
			$counts[ $skip['reason'] ] = ( $counts[ $skip['reason'] ] ?? 0 ) + 1;
		}
		return $counts;
	}

	/**
	 * One page of the skipped list, by attachment ID ascending.
	 *
	 * @param string $reason   Only this reason; empty for all.
	 * @param int    $page     Page, from 1.
	 * @param int    $per_page Rows per page, at most 100.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public static function list( string $reason = '', int $page = 1, int $per_page = 50 ): array {
		$per_page = max( 1, min( self::MAX_PER_PAGE, $per_page ) );
		$page     = max( 1, $page );

		$skips = self::skips();
		if ( '' !== $reason ) {
			$skips = array_filter(
				$skips,
				static function ( $skip ) use ( $reason ) {
					return $skip['reason'] === $reason;
				}
			);
		}

		$rows = array();
		foreach ( array_slice( $skips, ( $page - 1 ) * $per_page, $per_page, true ) as $id => $skip ) {
			$text   = self::text( $skip['reason'] );
			$rows[] = array(
				'id'        => $id,
				'title'     => get_the_title( $id ),
				'thumb_url' => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
				'reason'    => $skip['reason'],
				'label'     => $text['label'],
				'fix'       => $text['fix'],
				'detail'    => $skip['detail'],
				'time'      => $skip['time'],
				'learn'     => self::LEARN_MORE . '#' . $skip['reason'],
			);
		}
		return array(
			'rows'  => $rows,
			'total' => count( $skips ),
		);
	}

	/**
	 * Every stored skip, by attachment ID ascending: id to reason, detail and time. One query.
	 *
	 * @return array<int, array{reason: string, detail: string, time: int}>
	 */
	private static function skips(): array {
		global $wpdb;
		// A live count is the point; a cache would show a stale list. The query is prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id ASC",
				Record::META_SKIP
			),
			ARRAY_A
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			$value = maybe_unserialize( $row['meta_value'] );
			if ( ! is_array( $value ) ) {
				continue;
			}
			$reason                       = (string) ( $value['reason'] ?? 'error' );
			$out[ (int) $row['post_id'] ] = array(
				'reason' => in_array( $reason, Record::REASONS, true ) ? $reason : 'error',
				'detail' => (string) ( $value['detail'] ?? '' ),
				'time'   => (int) ( $value['time'] ?? 0 ),
			);
		}
		return $out;
	}
}
