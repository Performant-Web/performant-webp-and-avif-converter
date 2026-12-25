<?php
/**
 * AttachmentConverter: converts one attachment, the original and every size, in every format (SPEC §9, component 5).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Convert;

use Performant\ImageConversion\Batch\SkipLog;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;

/**
 * Never throws: a failure is stored as the attachment's skip reason, so an upload never fails because of us.
 */
class AttachmentConverter {

	/**
	 * Converts an attachment and writes its record or skip reason.
	 *
	 * @param int                       $id       Attachment ID.
	 * @param array<string, mixed>|null $metadata Attachment metadata; null reads it. The upload hook passes the fresh, unsaved one.
	 * @return array{status: string, made: int, skipped: int}
	 */
	public static function convert( int $id, ?array $metadata = null ): array {
		try {
			return self::run( $id, $metadata );
		} catch ( \Throwable $e ) {
			// A half-finished rebuild must not leave a record that no longer matches the files.
			Record::delete( $id );
			SkipLog::record( $id, 'error', $e->getMessage() );
			return self::result( 'skipped', 0, 0 );
		}
	}

	/**
	 * The work, in the order of the spec.
	 *
	 * @param int                       $id       Attachment ID.
	 * @param array<string, mixed>|null $metadata Metadata or null.
	 * @return array{status: string, made: int, skipped: int}
	 */
	private static function run( int $id, ?array $metadata ): array {
		$mime = (string) get_post_mime_type( $id );
		if ( ! Guard::is_candidate( $mime ) || ! apply_filters( 'perfconv_should_convert', true, $id ) ) {
			return self::result( 'not_candidate', 0, 0 );
		}

		$formats = array_values( array_filter( Settings::formats(), array( Probe::class, 'can' ) ) );
		if ( ! $formats ) {
			return self::result( 'not_candidate', 0, 0 );
		}

		$metadata = $metadata ?? wp_get_attachment_metadata( $id );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$sources  = self::sources( $id, $metadata );

		$full = $sources['full']['path'] ?? '';
		if ( '' !== $full && Guard::is_animated( $full, $mime ) ) {
			Record::delete( $id );
			SkipLog::record( $id, 'animated' );
			return self::result( 'skipped', 0, 0 );
		}

		// A rebuild starts from nothing, so a stale record, skip or copy of a dropped size never survives.
		if ( null !== Record::get( $id ) ) {
			Remover::remove_files( $id, true );
		}
		$sizes   = array();
		$made    = 0;
		$skipped = 0;
		$first   = null;
		$quality = array();
		foreach ( $sources as $key => $source ) {
			$entry    = self::convert_source( $source['path'], $mime, $formats, $quality );
			$made    += count( $entry['copies'] );
			$skipped += count( $entry['skipped'] );
			if ( $entry['skipped'] && ( null === $first || 'full' === $key ) ) {
				$first = (string) reset( $entry['skipped'] );
			}
			$sizes[ $key ] = array(
				'file'    => basename( $source['path'] ),
				'bytes'   => $entry['bytes'],
				'width'   => $source['width'],
				'copies'  => $entry['copies'],
				'skipped' => $entry['skipped'],
			);
		}

		if ( 0 === $made ) {
			Record::delete( $id );
			SkipLog::record( $id, $first ?? 'unsupported' );
			return self::result( 'skipped', 0, $skipped );
		}

		Record::save(
			$id,
			array(
				'v'       => 1,
				'time'    => time(),
				'quality' => $quality,
				'sizes'   => $sizes,
			)
		);
		Record::clear_skip( $id );
		return self::result( 'converted', $made, $skipped );
	}

	/**
	 * Converts one source in every format.
	 *
	 * @param string             $path    Absolute path of the source.
	 * @param string             $mime    Its mime type.
	 * @param string[]           $formats Formats to make.
	 * @param array<string, int> $quality Filled with the quality used per format.
	 * @return array<string, mixed>
	 */
	private static function convert_source( string $path, string $mime, array $formats, array &$quality ): array {
		$entry  = array(
			'copies'  => array(),
			'skipped' => array(),
			'bytes'   => is_file( $path ) ? (int) filesize( $path ) : 0,
		);
		$reason = Guard::check( $path, $mime );
		foreach ( $formats as $format ) {
			if ( null !== $reason ) {
				$entry['skipped'][ $format ] = $reason;
				continue;
			}
			$q      = Settings::quality( $format );
			$result = Converter::convert( $path, $format, $q );
			if ( isset( $result['skip'] ) ) {
				$entry['skipped'][ $format ] = $result['skip'];
			} elseif ( isset( $result['file'] ) && SizeCheck::keep( $path, $path . '.' . $format ) ) {
				$entry['copies'][ $format ] = array(
					'file'  => $result['file'],
					'bytes' => (int) filesize( $path . '.' . $format ),
				);
				$quality[ $format ]         = $q;
			} else {
				$entry['skipped'][ $format ] = 'not_smaller';
			}
		}
		return $entry;
	}

	/**
	 * Sources in order: original, full, then sizes by width ascending. A file shared by two keys appears once.
	 *
	 * @param int                  $id       Attachment ID.
	 * @param array<string, mixed> $metadata Metadata.
	 * @return array<string, array{path: string, width: int}>
	 */
	private static function sources( int $id, array $metadata ): array {
		$full = (string) get_attached_file( $id );
		if ( '' === $full ) {
			return array();
		}
		$dir  = dirname( $full );
		$out  = array();
		$seen = array();
		$add  = static function ( string $key, string $path, int $width ) use ( &$out, &$seen ) {
			if ( isset( $seen[ $path ] ) ) {
				return;
			}
			$seen[ $path ] = true;
			$out[ $key ]   = array(
				'path'  => $path,
				'width' => $width,
			);
		};

		if ( ! empty( $metadata['original_image'] ) ) {
			$add( 'original', path_join( $dir, basename( (string) $metadata['original_image'] ) ), 0 );
		}
		$add( 'full', $full, (int) ( $metadata['width'] ?? 0 ) );

		$sizes = is_array( $metadata['sizes'] ?? null ) ? $metadata['sizes'] : array();
		uasort(
			$sizes,
			static function ( $a, $b ) {
				return (int) ( $a['width'] ?? 0 ) <=> (int) ( $b['width'] ?? 0 );
			}
		);
		foreach ( $sizes as $key => $data ) {
			if ( ! empty( $data['file'] ) ) {
				$add( (string) $key, path_join( $dir, basename( (string) $data['file'] ) ), (int) ( $data['width'] ?? 0 ) );
			}
		}
		return $out;
	}

	/**
	 * The result array.
	 *
	 * @param string $status  Status.
	 * @param int    $made    Copies kept.
	 * @param int    $skipped Copies skipped.
	 * @return array{status: string, made: int, skipped: int}
	 */
	private static function result( string $status, int $made, int $skipped ): array {
		return array(
			'status'  => $status,
			'made'    => $made,
			'skipped' => $skipped,
		);
	}
}
