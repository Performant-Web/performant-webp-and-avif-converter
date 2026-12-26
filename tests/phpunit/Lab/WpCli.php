<?php
/**
 * A minimal WP_CLI double for the command tests; loaded only when the real class is absent.
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests\Lab;

/**
 * Records what the command prints and turns error() into an exception.
 */
class WpCli {

	/**
	 * Lines passed to log().
	 *
	 * @var string[]
	 */
	public static array $logs = array();

	/**
	 * Messages passed to success().
	 *
	 * @var string[]
	 */
	public static array $successes = array();

	/**
	 * Questions passed to confirm().
	 *
	 * @var string[]
	 */
	public static array $confirms = array();

	/**
	 * Clears the recordings.
	 */
	public static function reset(): void {
		self::$logs      = array();
		self::$successes = array();
		self::$confirms  = array();
	}

	/**
	 * Records a line.
	 *
	 * @param string $message Line.
	 */
	public static function log( $message ): void {
		self::$logs[] = (string) $message;
	}

	/**
	 * Records a success message.
	 *
	 * @param string $message Message.
	 */
	public static function success( $message ): void {
		self::$successes[] = (string) $message;
	}

	/**
	 * Records the question; --yes skips it as in WP-CLI.
	 *
	 * @param string $question   Question.
	 * @param array  $assoc_args Flags.
	 */
	public static function confirm( $question, $assoc_args = array() ): void {
		if ( empty( $assoc_args['yes'] ) ) {
			self::$confirms[] = (string) $question;
		}
	}

	/**
	 * Like WP-CLI's exit 1.
	 *
	 * @param string $message Message.
	 * @throws \RuntimeException Always.
	 */
	public static function error( $message ): void {
		throw new \RuntimeException( (string) $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	/**
	 * Records each table row as a JSON line.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 */
	public static function format_items( array $rows ): void {
		foreach ( $rows as $row ) {
			self::$logs[] = 'row ' . wp_json_encode( $row );
		}
	}
}
