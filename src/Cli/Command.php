<?php
/**
 * Command: `wp webp-avif` (SPEC F9, §9 component 16).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Cli;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Files\Checker;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Store\Record;
use WP_CLI;

/**
 * Convert, inspect and remove WebP and AVIF copies, on the same jobs the screen uses.
 */
final class Command {

	private const LOCK_WAIT = 2;
	private const LOCK_MAX  = 60;

	/**
	 * Converts the Media Library. A run that was interrupted is continued.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : List what would be converted and change nothing.
	 *
	 * @param string[]             $args       Positional arguments (none).
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function convert( $args = array(), $assoc_args = array() ): void {
		unset( $args );
		if ( ! Probe::can( 'webp' ) && ! Probe::can( 'avif' ) ) {
			WP_CLI::error( 'This server cannot make WebP or AVIF.' );
			return;
		}
		if ( ! empty( $assoc_args['dry-run'] ) ) {
			$this->dry_run();
			return;
		}
		$started = BulkRun::start();
		if ( is_wp_error( $started ) ) {
			WP_CLI::error( $started->get_error_message() );
			return;
		}
		$status = $this->drive( BulkRun::JOB );
		WP_CLI::success( sprintf( '%1$d converted, %2$d skipped.', $status['done'], $status['skipped'] ) );
	}

	/**
	 * Shows what this server can make, the counts and the jobs.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * @param string[]             $args       Positional arguments (none).
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function status( $args = array(), $assoc_args = array() ): void {
		unset( $args );
		$data = array(
			'probe'  => Probe::sentence( Probe::result() ),
			'counts' => Record::counts(),
			'runs'   => array(
				BulkRun::JOB => Jobs::status( BulkRun::JOB ),
				Remover::JOB => Jobs::status( Remover::JOB ),
				Checker::JOB => Jobs::status( Checker::JOB ),
			),
		);
		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::log( (string) wp_json_encode( $data ) );
			return;
		}
		WP_CLI::log( $data['probe'] );
		$rows = array();
		foreach ( $data['counts'] as $name => $count ) {
			$rows[] = array(
				'item'  => 'images ' . $name,
				'value' => (string) $count,
			);
		}
		foreach ( $data['runs'] as $name => $run ) {
			$rows[] = array(
				'item'  => $name,
				'value' => sprintf( '%1$s, %2$d done, %3$d skipped', $run['state'], $run['done'], $run['skipped'] ),
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'item', 'value' ) );
	}

	/**
	 * Removes converted copies. Originals are never touched.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Attachment IDs.
	 *
	 * [--all]
	 * : Remove the copies of every image.
	 *
	 * [--yes]
	 * : Do not ask before --all.
	 *
	 * @param string[]             $args       Attachment IDs.
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function remove( $args = array(), $assoc_args = array() ): void {
		if ( ! empty( $assoc_args['all'] ) ) {
			WP_CLI::confirm( 'Remove the converted copies of every image?', $assoc_args );
			Remover::start_all();
			$status = $this->drive( Remover::JOB );
			WP_CLI::success( sprintf( 'Removed the copies of %d images.', $status['done'] ) );
			return;
		}
		if ( ! $args ) {
			WP_CLI::error( 'Give one or more attachment IDs, or --all.' );
			return;
		}
		$ids = array();
		foreach ( $args as $arg ) {
			$id = (int) $arg;
			if ( $id < 1 || 'attachment' !== get_post_type( $id ) ) {
				WP_CLI::error( sprintf( '%s is not an attachment.', (string) $arg ) );
				return;
			}
			$ids[] = $id;
		}
		$files = 0;
		foreach ( $ids as $id ) {
			$files += Remover::remove( $id );
		}
		WP_CLI::success( sprintf( 'Removed %d files.', $files ) );
	}

	/**
	 * Lists what a run would do, in run order. Writes nothing.
	 */
	private function dry_run(): void {
		$rows   = array();
		$counts = array();
		$after  = 0;
		for ( $id = BulkRun::next( $after ); null !== $id; $id = BulkRun::next( $after ) ) {
			$action = BulkRun::eligible( $id );
			$rows[] = array(
				'ID'     => $id,
				'file'   => wp_basename( (string) get_attached_file( $id ) ),
				'action' => $action,
			);

			$counts[ $action ] = ( $counts[ $action ] ?? 0 ) + 1;

			$after = $id;
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'ID', 'file', 'action' ) );
		foreach ( $counts as $action => $count ) {
			WP_CLI::log( sprintf( '%1$s: %2$d', $action, $count ) );
		}
	}

	/**
	 * Runs steps of a job until it is done or cancelled, one progress line each.
	 *
	 * @param string $name Job name.
	 * @return array{state:string, done:int, skipped:int, total:int}
	 */
	private function drive( string $name ): array {
		$waited = 0;
		do {
			$before = Jobs::status( $name );
			Jobs::run_step( $name );
			$status = Jobs::status( $name );
			if ( $status['updated'] === $before['updated'] && $status['cursor'] === $before['cursor'] && $status['done'] === $before['done'] && $this->active( $status ) ) {
				// Another process holds the lock.
				if ( $waited >= self::LOCK_MAX ) {
					WP_CLI::error( 'Another run holds the lock. Try again when it finishes.' );
					return $status;
				}
				sleep( self::LOCK_WAIT ); // phpcs:ignore WordPress.WP.AlternativeFunctions.sleep_sleep -- CLI waits for a lock.
				$waited += self::LOCK_WAIT;
				continue;
			}
			$waited = 0;
			WP_CLI::log( sprintf( '%1$d done, %2$d skipped, %3$d left', $status['done'], $status['skipped'], max( 0, $status['total'] - $status['done'] - $status['skipped'] ) ) );
		} while ( $this->active( $status ) );
		return $status;
	}

	/**
	 * Whether a job state still has work.
	 *
	 * @param array<string, mixed> $status From Jobs::status().
	 */
	private function active( array $status ): bool {
		return in_array( $status['state'], array( 'running', 'cancelling' ), true );
	}
}
