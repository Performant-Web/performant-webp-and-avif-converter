<?php
/**
 * NetworkRunner: walks a multisite network one site at a time (SPEC F10, §9 component 18).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Cli;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Core\Events;

/**
 * Switches to each site, runs a callback there (convert, dry run, status or "Remove all") and returns one summary row per site. It stores nothing of its
 * own: the callback uses the site's own job, lock and run state. Loaded only by Cli\Command.
 */
final class NetworkRunner {

	/**
	 * Sites read per get_sites() call, so a large network is never loaded at once.
	 *
	 * @var int
	 */
	private int $page_size;

	/**
	 * Sets how many site IDs are read per page.
	 *
	 * @param int $page_size Sites per page of site IDs.
	 */
	public function __construct( int $page_size = 100 ) {
		$this->page_size = max( 1, $page_size );
	}

	/**
	 * Runs $per_site on every site, in site ID order.
	 *
	 * @param string   $mode     "convert", "dry-run", "remove" or "status". Only convert and dry-run need an encoder.
	 * @param callable $per_site Called as ( int $site_id ): array with any of done, skipped, left, failed, message.
	 * @return array<int, array<string, mixed>> One row per site.
	 */
	public function run( string $mode, callable $per_site ): array {
		if ( ! is_multisite() ) {
			return array();
		}
		$rows   = array();
		$offset = 0;
		$count  = 0;
		do {
			$ids = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => $this->page_size,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			foreach ( $ids as $id ) {
				$rows[] = $this->run_site( (int) $id, $mode, $per_site );
			}
			$offset += $this->page_size;
			$count   = count( $ids );
		} while ( $count >= $this->page_size );
		return $rows;
	}

	/**
	 * Runs one site, with that site switched and always restored.
	 *
	 * @param int      $id       Site ID.
	 * @param string   $mode     Mode.
	 * @param callable $per_site Callback.
	 * @return array<string, mixed> The row.
	 */
	private function run_site( int $id, string $mode, callable $per_site ): array {
		switch_to_blog( $id );
		try {
			$row = $this->row( $id, 'inactive' );
			if ( ! $this->is_active() ) {
				$row['message'] = __( 'plugin not active on this site', 'performant-webp-and-avif-converter' );
				return $row;
			}
			if ( in_array( $mode, array( 'convert', 'dry-run' ), true ) && ! Probe::can( 'webp' ) && ! Probe::can( 'avif' ) ) {
				$row['state']   = 'cannot';
				$row['failed']  = true;
				$row['message'] = Probe::sentence( Probe::result() );
				return $row;
			}
			return $this->call( $row, $mode, $per_site );
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Calls the callback and merges its result; a throw becomes a failed row and an event.
	 *
	 * @param array<string, mixed> $row      Row so far.
	 * @param string               $mode     Mode.
	 * @param callable             $per_site Callback.
	 * @return array<string, mixed> The row.
	 */
	private function call( array $row, string $mode, callable $per_site ): array {
		$states       = array(
			'convert' => 'converted',
			'remove'  => 'removed',
		);
		$row['state'] = $states[ $mode ] ?? $mode;
		try {
			$result = $per_site( $row['site_id'] );
			foreach ( array( 'done', 'skipped', 'left' ) as $key ) {
				if ( isset( $result[ $key ] ) ) {
					$row[ $key ] = (int) $result[ $key ];
				}
			}
			$row['failed']  = ! empty( $result['failed'] );
			$row['message'] = isset( $result['message'] ) ? (string) $result['message'] : '';
			if ( $row['failed'] ) {
				$row['state'] = 'failed';
			}
		} catch ( \Throwable $e ) {
			$row['state']   = 'failed';
			$row['failed']  = true;
			$row['message'] = $e->getMessage();
			Events::failure( 'failure', $e->getMessage(), array( 'code' => 'network_site_failed' ) );
		}
		return $row;
	}

	/**
	 * A blank row.
	 *
	 * @param int    $id    Site ID.
	 * @param string $state State.
	 * @return array<string, mixed>
	 */
	private function row( int $id, string $state ): array {
		return array(
			'site_id' => $id,
			'url'     => home_url(),
			'state'   => $state,
			'done'    => 0,
			'skipped' => 0,
			'left'    => 0,
			'failed'  => false,
			'message' => '',
		);
	}

	/**
	 * Whether the plugin is active on the current site.
	 */
	private function is_active(): bool {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$basename = plugin_basename( PERFCONV_FILE );
		if ( is_plugin_active_for_network( $basename ) ) {
			return true;
		}
		return in_array( $basename, (array) get_option( 'active_plugins', array() ), true );
	}
}
