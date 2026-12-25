<?php
/**
 * Events: the log of failures and skips (CORE C6, SPEC §9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Core;

/**
 * Keeps the last 30 days and at most 1,000 entries in one option that is not autoloaded. Entries hold a
 * time, a type, a reason code, an object id and a message; no IP, email or path outside uploads.
 */
final class Events {

	public const OPTION = 'perfconv_log';

	private const MAX_ROWS    = 1000;
	private const MAX_AGE     = 30 * DAY_IN_SECONDS;
	private const MAX_MESSAGE = 300;

	/**
	 * Adds an entry.
	 *
	 * @param string               $type Kind of event, such as "skip" or "failure".
	 * @param array<string, mixed> $data Optional code, object_id and message.
	 */
	public static function record( string $type, array $data = array() ): void {
		$entries   = self::load();
		$entries[] = array(
			'time'      => time(),
			'type'      => $type,
			'code'      => isset( $data['code'] ) ? (string) $data['code'] : '',
			'object_id' => isset( $data['object_id'] ) ? (int) $data['object_id'] : 0,
			'message'   => isset( $data['message'] ) ? mb_substr( (string) $data['message'], 0, self::MAX_MESSAGE ) : '',
		);
		// The third argument keeps the option out of autoload, whether it is new or old.
		update_option( self::OPTION, self::trim( $entries ), false );
	}

	/**
	 * Adds a failure with a message the owner can read.
	 *
	 * @param string               $type    Kind of failure.
	 * @param string               $message What went wrong.
	 * @param array<string, mixed> $data    Optional code and object_id.
	 */
	public static function failure( string $type, string $message, array $data = array() ): void {
		self::record( $type, array_merge( $data, array( 'message' => $message ) ) );
	}

	/**
	 * The newest entries first.
	 *
	 * @param int $limit How many to return.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $limit = 20 ): array {
		return array_slice( array_reverse( self::sorted( self::load() ) ), 0, max( 0, $limit ) );
	}

	/**
	 * The saved entries.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function load(): array {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? array_values( $entries ) : array();
	}

	/**
	 * Oldest first. The sort is stable, so entries from the same second keep the order they were written in.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sorted( array $entries ): array {
		usort(
			$entries,
			static fn( array $a, array $b ): int => ( $a['time'] ?? 0 ) <=> ( $b['time'] ?? 0 )
		);
		return $entries;
	}

	/**
	 * Drops what is older than 30 days, then the oldest beyond 1,000.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 * @return array<int, array<string, mixed>>
	 */
	private static function trim( array $entries ): array {
		$oldest  = time() - self::MAX_AGE;
		$entries = array_filter(
			$entries,
			static fn( array $entry ): bool => ( $entry['time'] ?? 0 ) >= $oldest
		);
		return array_slice( self::sorted( $entries ), -self::MAX_ROWS );
	}
}
