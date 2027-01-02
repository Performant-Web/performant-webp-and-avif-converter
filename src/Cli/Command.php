<?php
/**
 * Command: `wp webp-avif` (SPEC F9, §9 component 16).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Cli;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Batch\SkipLog;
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
	 * Put before each progress line; "Site <id>: " under --network.
	 *
	 * @var string
	 */
	private string $prefix = '';

	/**
	 * Under --network a held lock fails that site instead of stopping the command.
	 *
	 * @var bool
	 */
	private bool $network = false;

	/**
	 * Seconds to wait for another run's lock before giving up.
	 *
	 * @var int
	 */
	private int $lock_max;

	/**
	 * WP-CLI makes the command with no arguments; tests pass a shorter lock wait.
	 *
	 * @param int $lock_max Seconds to wait for a held lock.
	 */
	public function __construct( int $lock_max = self::LOCK_MAX ) {
		$this->lock_max = max( 0, $lock_max );
	}

	/**
	 * Converts the Media Library. A run that was interrupted is continued.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : List what would be converted and change nothing.
	 *
	 * [--network]
	 * : On a multisite network, run each site in turn and end with one line per site.
	 *
	 * @param string[]             $args       Positional arguments (none).
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function convert( $args = array(), $assoc_args = array() ): void {
		unset( $args );
		if ( ! empty( $assoc_args['network'] ) ) {
			$this->convert_network( ! empty( $assoc_args['dry-run'] ) );
			return;
		}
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
	 * [--network]
	 * : On a multisite network, one row per site.
	 *
	 * @param string[]             $args       Positional arguments (none).
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function status( $args = array(), $assoc_args = array() ): void {
		unset( $args );
		if ( ! empty( $assoc_args['network'] ) ) {
			$this->status_network( (string) ( $assoc_args['format'] ?? 'table' ) );
			return;
		}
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
	 * [--network]
	 * : With --all, on a multisite network, remove the copies on each site in turn and end with one line per site.
	 *
	 * [--yes]
	 * : Do not ask before --all.
	 *
	 * @param string[]             $args       Attachment IDs.
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function remove( $args = array(), $assoc_args = array() ): void {
		if ( ! empty( $assoc_args['network'] ) ) {
			$this->remove_network( empty( $assoc_args['all'] ) || array() !== $args, $assoc_args );
			return;
		}
		if ( ! empty( $assoc_args['all'] ) ) {
			WP_CLI::confirm( 'Remove the converted copies of every image?', $assoc_args );
			$status = $this->remove_all_here();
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
	 * Runs convert, or the dry run, on every site, then prints one line per site.
	 *
	 * @param bool $dry_run Whether to only list.
	 */
	private function convert_network( bool $dry_run ): void {
		$this->require_network();
		if ( $dry_run ) {
			( new NetworkRunner() )->run(
				'dry-run',
				function ( int $id ): array {
					WP_CLI::log( sprintf( 'Site %1$d (%2$s)', $id, home_url() ) );
					$this->dry_run();
					return array();
				}
			);
			return;
		}
		$rows = ( new NetworkRunner() )->run( 'convert', fn( int $id ): array => $this->convert_site( $id ) );
		if ( $this->print_sites( $rows, "See each site's Skipped list." ) ) {
			WP_CLI::success( sprintf( 'Converted %d sites.', count( wp_list_filter( $rows, array( 'state' => 'converted' ) ) ) ) );
		}
	}

	/**
	 * Runs "Remove all" on every site after one confirmation, then prints one line per site.
	 *
	 * @param bool                 $not_all    Whether --all is missing or IDs were given.
	 * @param array<string,string> $assoc_args Flags, for --yes.
	 */
	private function remove_network( bool $not_all, array $assoc_args ): void {
		$this->require_network();
		if ( $not_all ) {
			WP_CLI::error( 'Use --all with --network: attachment IDs belong to one site.' );
			return;
		}
		WP_CLI::confirm( 'Remove the converted copies of every image on every site of this network?', $assoc_args );
		$rows = ( new NetworkRunner() )->run(
			'remove',
			fn( int $id ): array => $this->on_site( $id, fn(): array => array( 'done' => $this->remove_all_here()['done'] ) )
		);
		if ( $this->print_sites( $rows, "See each site's event log." ) ) {
			WP_CLI::success( sprintf( 'Removed the copies on %d sites.', count( wp_list_filter( $rows, array( 'state' => 'removed' ) ) ) ) );
		}
	}

	/**
	 * Starts and drives "Remove all" on the current site.
	 *
	 * @return array{state:string, done:int, skipped:int, total:int}
	 */
	private function remove_all_here(): array {
		Remover::start_all();
		return $this->drive( Remover::JOB );
	}

	/**
	 * Prints one summary line per site and, when any failed, stops with exit 1.
	 *
	 * @param array<int, array<string, mixed>> $rows  NetworkRunner rows.
	 * @param string                           $where Where to look for the reasons.
	 * @return bool Whether every site finished.
	 */
	private function print_sites( array $rows, string $where ): bool {
		$failed = array();
		foreach ( $rows as $row ) {
			WP_CLI::log( sprintf( 'Site %1$d (%2$s): %3$s', $row['site_id'], $row['url'], $this->summary( $row ) ) );
			if ( $row['failed'] ) {
				$failed[] = $row['site_id'];
			}
		}
		if ( $failed ) {
			WP_CLI::error( sprintf( 'These sites failed: %1$s. %2$s', implode( ', ', $failed ), $where ) );
			return false;
		}
		return true;
	}

	/**
	 * The words after a site's name in the --network summary.
	 *
	 * @param array<string, mixed> $row A NetworkRunner row.
	 */
	private function summary( array $row ): string {
		switch ( $row['state'] ) {
			case 'inactive':
				return 'plugin not active on this site';
			case 'cannot':
				return 'cannot convert here: ' . $row['message'];
			case 'failed':
				return 'failed: ' . $row['message'];
			case 'removed':
				return sprintf( '%d images done', $row['done'] );
		}
		return sprintf( '%1$d done, %2$d skipped, %3$d left', $row['done'], $row['skipped'], $row['left'] );
	}

	/**
	 * One status row per site; starts no job.
	 *
	 * @param string $format table or json.
	 */
	private function status_network( string $format ): void {
		$this->require_network();
		$rows = array();
		foreach ( ( new NetworkRunner() )->run( 'status', fn(): array => $this->site_counts() ) as $row ) {
			$rows[] = array(
				'site'      => $row['site_id'],
				'url'       => $row['url'],
				'state'     => $row['state'],
				'converted' => $row['done'],
				'skipped'   => $row['skipped'],
				'left'      => $row['left'],
			);
		}
		if ( 'json' === $format ) {
			WP_CLI::log( (string) wp_json_encode( $rows ) );
			return;
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'site', 'url', 'state', 'converted', 'skipped', 'left' ) );
	}

	/**
	 * Record::counts() of the current site, as a NetworkRunner result.
	 *
	 * @return array<string, int>
	 */
	private function site_counts(): array {
		$counts = Record::counts();
		return array(
			'done'    => $counts['converted'],
			'skipped' => $counts['skipped'],
			'left'    => max( 0, $counts['total'] - $counts['converted'] - $counts['skipped'] ),
		);
	}

	/**
	 * Stops with exit 1 before anything runs when this is not a network.
	 */
	private function require_network(): void {
		if ( ! is_multisite() ) {
			WP_CLI::error( 'This is not a multisite network.' );
		}
	}

	/**
	 * Converts the current site for --network: the same run and step limits as convert.
	 *
	 * @param int $site_id Site ID.
	 * @return array<string, mixed> A NetworkRunner row result.
	 */
	private function convert_site( int $site_id ): array {
		$before  = $this->failures();
		$started = BulkRun::start();
		if ( is_wp_error( $started ) ) {
			return array(
				'failed'  => true,
				'message' => $started->get_error_message(),
			);
		}
		$status = $this->on_site( $site_id, fn(): array => $this->drive( BulkRun::JOB ) );
		$result = array(
			'done'    => $status['done'],
			'skipped' => $status['skipped'],
			'left'    => max( 0, $status['total'] - $status['done'] - $status['skipped'] ),
		);
		if ( 'done' !== $status['state'] || $this->failures() > $before ) {
			$result['failed']  = true;
			$result['message'] = 'done' === $status['state'] ? 'could not write converted files' : 'the run ended ' . $status['state'];
		}
		return $result;
	}

	/**
	 * Calls $work with the "Site <id>: " prefix and the --network lock rule, both reset afterwards.
	 *
	 * @param int      $site_id Site ID.
	 * @param callable $work    What to do on the current site.
	 * @return mixed What $work returns.
	 */
	private function on_site( int $site_id, callable $work ) {
		$this->prefix  = sprintf( 'Site %d: ', $site_id );
		$this->network = true;
		try {
			return $work();
		} finally {
			$this->prefix  = '';
			$this->network = false;
		}
	}

	/**
	 * Skipped attachments whose copies could not be written.
	 */
	private function failures(): int {
		$counts = SkipLog::counts();
		return ( $counts['write_failed'] ?? 0 ) + ( $counts['error'] ?? 0 );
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
	 * @throws \RuntimeException Under --network when another run holds this site's lock; NetworkRunner fails the site.
	 */
	private function drive( string $name ): array {
		$waited = 0;
		do {
			$before = Jobs::status( $name );
			Jobs::run_step( $name );
			$status = Jobs::status( $name );
			if ( $status['updated'] === $before['updated'] && $status['cursor'] === $before['cursor'] && $status['done'] === $before['done'] && $this->active( $status ) ) {
				// Another process holds the lock.
				if ( $waited >= $this->lock_max ) {
					if ( $this->network ) {
						throw new \RuntimeException( 'another run holds the lock' );
					}
					WP_CLI::error( 'Another run holds the lock. Try again when it finishes.' );
					return $status;
				}
				sleep( self::LOCK_WAIT ); // phpcs:ignore WordPress.WP.AlternativeFunctions.sleep_sleep -- CLI waits for a lock.
				$waited += self::LOCK_WAIT;
				continue;
			}
			$waited = 0;
			WP_CLI::log( $this->prefix . sprintf( '%1$d done, %2$d skipped, %3$d left', $status['done'], $status['skipped'], max( 0, $status['total'] - $status['done'] - $status['skipped'] ) ) );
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
