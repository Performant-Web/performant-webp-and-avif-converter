<?php
/**
 * Cli\Command: wp webp-avif remove --all --network (SPEC F10, §15.9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Cli\Command;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\WpCli;
use WP_UnitTestCase;

if ( ! class_exists( 'WP_CLI', false ) ) {
	require_once __DIR__ . '/Lab/WpCli.php';
	require_once __DIR__ . '/Lab/WpCliUtils.php';
	class_alias( WpCli::class, 'WP_CLI' );
}

/**
 * Three sites, in site ID order: the starting one and two new ones, each with two converted images.
 */
class NetworkRemoveTest extends WP_UnitTestCase {

	/**
	 * Site IDs in ascending order.
	 *
	 * @var int[]
	 */
	private array $sites = array();

	/**
	 * Attachment IDs per site.
	 *
	 * @var array<int, int[]>
	 */
	private array $images = array();

	public function set_up() {
		parent::set_up();
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		WpCli::reset();
		BulkRun::register();
		Remover::register();
		if ( ! is_multisite() ) {
			return;
		}
		$this->sites = array( get_current_blog_id(), self::factory()->blog->create(), self::factory()->blog->create() );
		sort( $this->sites );
		$probe = Probe::result();
		foreach ( $this->sites as $site ) {
			switch_to_blog( $site );
			update_option( 'active_plugins', array( plugin_basename( PERFCONV_FILE ) ) );
			set_transient( Probe::TRANSIENT, $probe, HOUR_IN_SECONDS );
			delete_option( Jobs::OPTION );
			$this->images[ $site ] = array();
			for ( $i = 0; $i < 2; $i++ ) {
				$id = Attachments::create( 'photo.jpg' );
				Remover::remove( $id );
				Record::clear_skip( $id );
				$this->images[ $site ][] = $id;
			}
			restore_current_blog();
		}
		update_site_option( 'active_sitewide_plugins', array() );
		$this->assertNull( $this->run_command( 'convert', array( 'network' => true ) ) );
		WpCli::reset();
	}

	/**
	 * Skips the test on a single site install.
	 */
	private function needs_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite: run by bin/check --gate (multisite run).' );
		}
	}

	/**
	 * Runs the command and returns the WP_CLI::error message, or null when it ended without one.
	 *
	 * @param string               $sub   convert or remove.
	 * @param array<string, mixed> $flags Flags.
	 * @param string[]             $args  Positional arguments.
	 */
	private function run_command( string $sub, array $flags, array $args = array() ): ?string {
		try {
			( new Command( 0 ) )->$sub( $args, $flags );
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return null;
	}

	/**
	 * Runs remove --all --network --yes.
	 */
	private function remove_network(): ?string {
		return $this->run_command(
			'remove',
			array(
				'all'     => true,
				'network' => true,
				'yes'     => true,
			)
		);
	}

	/**
	 * The summary lines, one per site.
	 *
	 * @return string[]
	 */
	private function summary(): array {
		return array_values( preg_grep( '/^Site \d+ \(/', WpCli::$logs ) );
	}

	/**
	 * Copies and records of one site's images.
	 *
	 * @param int $site Site ID.
	 * @return array{copies: int, records: int}
	 */
	private function state( int $site ): array {
		switch_to_blog( $site );
		$state = array(
			'copies'  => 0,
			'records' => 0,
		);
		foreach ( $this->images[ $site ] as $id ) {
			$state['copies']  += count( Attachments::copies( $id ) );
			$state['records'] += null === Record::get( $id ) ? 0 : 1;
		}
		restore_current_blog();
		return $state;
	}

	/**
	 * Sha1 of every original file (all sizes) on every site.
	 *
	 * @return array<string, string>
	 */
	private function originals(): array {
		$sums = array();
		foreach ( $this->sites as $site ) {
			switch_to_blog( $site );
			foreach ( $this->images[ $site ] as $id ) {
				$file = (string) get_attached_file( $id );
				$dir  = dirname( $file );
				$meta = wp_get_attachment_metadata( $id );
				$all  = array( $file );
				foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
					$all[] = $dir . '/' . $size['file'];
				}
				foreach ( $all as $path ) {
					$sums[ $path ] = (string) sha1_file( $path );
				}
			}
			restore_current_blog();
		}
		return $sums;
	}

	public function test_removes_copies_on_active_sites_and_leaves_the_rest(): void {
		$this->needs_network();
		list( $first, $inactive, $third ) = $this->sites;
		$this->assertSame( 2, $this->state( $first )['records'] );
		switch_to_blog( $inactive );
		update_option( 'active_plugins', array() );
		restore_current_blog();
		$inactive_before = $this->state( $inactive );
		$this->assertSame( 2, $inactive_before['records'] );
		$originals = $this->originals();

		switch_to_blog( $first );
		$stranger = Attachments::create( 'photo.jpg' );
		Remover::remove( $stranger );
		Record::clear_skip( $stranger );
		$not_ours = get_attached_file( $stranger ) . '.webp';
		file_put_contents( $not_ours, 'not ours' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A file another tool made.
		restore_current_blog();

		$this->assertNull( $this->remove_network() );

		foreach ( array( $first, $third ) as $site ) {
			$this->assertSame(
				array(
					'copies'  => 0,
					'records' => 0,
				),
				$this->state( $site )
			);
		}
		$this->assertSame( $inactive_before, $this->state( $inactive ) );
		$summary = $this->summary();
		$this->assertCount( 3, $summary );
		$this->assertStringEndsWith( ': 2 images done', $summary[0] );
		$this->assertStringEndsWith( ': plugin not active on this site', $summary[1] );
		$this->assertStringEndsWith( ': 2 images done', $summary[2] );
		$this->assertNotEmpty( preg_grep( '/^Site ' . $third . ': /', WpCli::$logs ) );
		$this->assertSame( array(), WpCli::$confirms );
		$this->assertSame( $originals, $this->originals() );
		$this->assertFileExists( $not_ours );
		$this->assertSame( $first, get_current_blog_id() );
	}

	public function test_a_site_with_a_held_lock_fails_alone(): void {
		$this->needs_network();
		list( $first, $locked, $third ) = $this->sites;
		switch_to_blog( $locked );
		add_option( 'perfconv_lock_' . Remover::JOB, time() + 1000, '', false );
		restore_current_blog();

		$error = $this->remove_network();

		$this->assertSame( "These sites failed: $locked. See each site's event log.", $error );
		$summary = $this->summary();
		$this->assertStringContainsString( 'failed: ', $summary[1] );
		$this->assertSame( 0, $this->state( $first )['copies'] );
		$this->assertSame( 0, $this->state( $third )['copies'] );
		$this->assertSame( 2, $this->state( $locked )['records'] );
		$this->assertSame( $first, get_current_blog_id() );
	}

	public function test_a_site_that_cannot_encode_still_has_its_copies_removed(): void {
		$this->needs_network();
		$site = $this->sites[1];
		switch_to_blog( $site );
		$probe         = Probe::result();
		$probe['webp'] = false;
		$probe['avif'] = false;
		set_transient( Probe::TRANSIENT, $probe, HOUR_IN_SECONDS );
		restore_current_blog();

		$this->assertNull( $this->remove_network() );

		$this->assertSame( 0, $this->state( $site )['copies'] );
		$this->assertSame( 0, $this->state( $site )['records'] );
	}

	public function test_ids_or_no_all_with_network_stop_and_change_nothing(): void {
		$this->needs_network();
		$before = $this->state( $this->sites[0] );
		$error  = 'Use --all with --network: attachment IDs belong to one site.';

		$this->assertSame( $error, $this->run_command( 'remove', array( 'network' => true ), array( '12' ) ) );
		$this->assertSame( $error, $this->run_command( 'remove', array( 'network' => true ) ) );
		$this->assertSame(
			$error,
			$this->run_command(
				'remove',
				array(
					'network' => true,
					'all'     => true,
				),
				array( (string) $this->images[ $this->sites[0] ][0] )
			)
		);
		$this->assertSame( $before, $this->state( $this->sites[0] ) );
		$this->assertSame( array(), WpCli::$confirms );
	}

	public function test_declining_the_one_question_touches_no_site(): void {
		$this->needs_network();
		WpCli::$decline = true;
		$switches       = 0;
		$count          = static function () use ( &$switches ) {
			++$switches;
		};
		add_action( 'switch_blog', $count );

		$error = $this->run_command(
			'remove',
			array(
				'all'     => true,
				'network' => true,
			)
		);
		remove_action( 'switch_blog', $count );

		$this->assertSame( 'declined', $error );
		$this->assertSame( array( 'Remove the converted copies of every image on every site of this network?' ), WpCli::$confirms );
		$this->assertSame( 0, $switches );
		foreach ( $this->sites as $site ) {
			$this->assertSame( 2, $this->state( $site )['records'] );
		}
	}

	public function test_network_on_a_single_site_install_stops_and_removes_nothing(): void {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Needs a single site: run by the normal PHPUnit run.' );
		}
		$id = Attachments::create( 'photo.jpg' );
		delete_option( Jobs::OPTION );
		$copies = Attachments::copies( $id );
		$meta   = get_post_meta( $id );

		$error = $this->run_command(
			'remove',
			array(
				'all'     => true,
				'network' => true,
				'yes'     => true,
			)
		);

		$this->assertSame( 'This is not a multisite network.', $error );
		$this->assertFalse( get_option( Jobs::OPTION ) );
		$this->assertSame( $copies, Attachments::copies( $id ) );
		$this->assertSame( $meta, get_post_meta( $id ) );
	}
}
