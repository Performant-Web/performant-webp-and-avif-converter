<?php
/**
 * Cli\Command: wp webp-avif convert --network and status --network (SPEC F10).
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
use Performant\ImageConversion\Tests\Lab\FailingEditor;
use Performant\ImageConversion\Tests\Lab\WpCli;
use WP_UnitTestCase;

if ( ! class_exists( 'WP_CLI', false ) ) {
	require_once __DIR__ . '/Lab/WpCli.php';
	require_once __DIR__ . '/Lab/WpCliUtils.php';
	class_alias( WpCli::class, 'WP_CLI' );
}

/**
 * Three sites, in site ID order: the starting one and two new ones.
 */
class NetworkConvertTest extends WP_UnitTestCase {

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

	/**
	 * "site:attachment" handed to the converter, in order.
	 *
	 * @var string[]
	 */
	private array $converted = array();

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
		add_filter(
			'perfconv_should_convert',
			function ( $convert, $id ) {
				$this->converted[] = get_current_blog_id() . ':' . (int) $id;
				return $convert;
			},
			10,
			2
		);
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
	 * @param string               $sub  convert or status.
	 * @param array<string, mixed> $args Flags.
	 */
	private function run_command( string $sub, array $args ): ?string {
		try {
			( new Command() )->$sub( array(), $args );
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return null;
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
	 * Post meta of our own on the current site.
	 */
	private function our_meta_count(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_perfconv\\_%'" );
	}

	/**
	 * Makes a site's writes of converted files fail: a read-only folder, or as root a failing editor.
	 *
	 * @param int $site Site ID.
	 * @return callable Undoes it.
	 */
	private function unwritable( int $site ): callable {
		switch_to_blog( $site );
		$dir = dirname( (string) get_attached_file( $this->images[ $site ][0] ) );
		restore_current_blog();
		if ( function_exists( 'posix_geteuid' ) && 0 !== posix_geteuid() ) {
			chmod( $dir, 0555 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- The test makes the folder read-only.
			return static function () use ( $dir ) {
				chmod( $dir, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restores the folder.
			};
		}
		$editor = static function ( $editors ) use ( $site ) {
			return get_current_blog_id() === $site ? array( FailingEditor::class ) : $editors;
		};
		add_filter( 'wp_image_editors', $editor );
		return static function () use ( $editor ) {
			remove_filter( 'wp_image_editors', $editor );
		};
	}

	public function test_inactive_and_unwritable_sites_and_a_converted_one() {
		$this->needs_network();
		list( $first, $inactive, $broken ) = $this->sites;
		switch_to_blog( $inactive );
		update_option( 'active_plugins', array() );
		restore_current_blog();
		$undo = $this->unwritable( $broken );
		try {
			$error = $this->run_command( 'convert', array( 'network' => true ) );
		} finally {
			$undo();
		}

		$summary = $this->summary();
		$this->assertCount( 3, $summary );
		foreach ( $this->sites as $i => $site ) {
			$this->assertStringStartsWith( "Site $site (", $summary[ $i ] );
		}
		$this->assertStringEndsWith( '2 done, 0 skipped, 0 left', $summary[0] );
		$this->assertStringEndsWith( 'plugin not active on this site', $summary[1] );
		$this->assertStringContainsString( 'failed: ', $summary[2] );
		$this->assertSame( "These sites failed: $broken. See each site's Skipped list.", $error );
		$this->assertSame( array(), WpCli::$successes );
		$this->assertSame( $first, get_current_blog_id() );

		switch_to_blog( $inactive );
		$this->assertSame( 0, $this->our_meta_count() );
		foreach ( $this->images[ $inactive ] as $id ) {
			$this->assertSame( array(), Attachments::copies( $id ) );
		}
		restore_current_blog();
		foreach ( $this->images[ $first ] as $id ) {
			$this->assertNotNull( Record::get( $id ) );
		}
	}

	public function test_a_killed_run_resumes_each_site_from_its_own_cursor() {
		$this->needs_network();
		$second = $this->sites[1];
		// One image per step, so the kill lands after the second site's first image.
		Jobs::register(
			BulkRun::JOB,
			array(
				'batch'      => 1,
				'time_limit' => 20,
				'callback'   => array( BulkRun::class, 'step' ),
			)
		);
		$killed = false;
		$kill   = static function ( $old, $value ) use ( $second, &$killed ) {
			unset( $old );
			if ( ! $killed && get_current_blog_id() === $second && 1 === (int) ( $value[ BulkRun::JOB ]['done'] ?? 0 ) ) {
				$killed = true;
				throw new \RuntimeException( 'killed' );
			}
		};
		add_action( 'update_option_' . Jobs::OPTION, $kill, 10, 2 );
		$this->run_command( 'convert', array( 'network' => true ) );
		remove_action( 'update_option_' . Jobs::OPTION, $kill, 10 );
		$this->assertTrue( $killed );
		$this->assertSame( $this->sites[0], get_current_blog_id() );

		BulkRun::register();
		WpCli::reset();
		$error = $this->run_command( 'convert', array( 'network' => true ) );

		$this->assertNull( $error );
		$this->assertSame( array( 'Converted 3 sites.' ), WpCli::$successes );
		$this->assertSame( array_unique( $this->converted ), $this->converted );
		$this->assertCount( 6, $this->converted );
		$first_lines = preg_grep( '/^Site ' . $this->sites[0] . ': /', WpCli::$logs );
		$this->assertCount( 1, $first_lines );
		switch_to_blog( $second );
		$this->assertSame( 'done', Jobs::status( BulkRun::JOB )['state'] );
		restore_current_blog();
	}

	public function test_network_on_a_single_site_install_stops_and_writes_nothing() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Needs a single site: run by the normal PHPUnit run.' );
		}
		$id = Attachments::create( 'photo.jpg' );
		Remover::remove( $id );
		Record::clear_skip( $id );
		delete_option( Jobs::OPTION );
		$meta = get_post_meta( $id );

		$this->assertSame( 'This is not a multisite network.', $this->run_command( 'convert', array( 'network' => true ) ) );
		$this->assertSame( 'This is not a multisite network.', $this->run_command( 'status', array( 'network' => true ) ) );
		$this->assertFalse( get_option( Jobs::OPTION ) );
		$this->assertSame( $meta, get_post_meta( $id ) );
	}

	public function test_dry_run_lists_each_site_and_changes_nothing() {
		$this->needs_network();
		$before = array();
		foreach ( $this->sites as $site ) {
			switch_to_blog( $site );
			$before[ $site ] = array( get_option( Jobs::OPTION ), array_map( 'get_post_meta', $this->images[ $site ] ) );
			restore_current_blog();
		}

		$flags = array(
			'network' => true,
			'dry-run' => true,
		);
		$this->assertNull( $this->run_command( 'convert', $flags ) );

		foreach ( $this->sites as $site ) {
			$this->assertContains( sprintf( 'Site %1$d (%2$s)', $site, get_home_url( $site ) ), WpCli::$logs );
			switch_to_blog( $site );
			$this->assertSame( $before[ $site ], array( get_option( Jobs::OPTION ), array_map( 'get_post_meta', $this->images[ $site ] ) ) );
			restore_current_blog();
		}
		$this->assertCount( 6, preg_grep( '/^row /', WpCli::$logs ) );
	}

	public function test_status_rows_match_each_sites_counts() {
		$this->needs_network();
		switch_to_blog( $this->sites[1] );
		Record::skip( $this->images[ $this->sites[1] ][0], 'not_smaller' );
		restore_current_blog();

		$flags = array(
			'network' => true,
			'format'  => 'json',
		);
		$this->assertNull( $this->run_command( 'status', $flags ) );

		$rows = json_decode( (string) end( WpCli::$logs ), true );
		$this->assertSame( $this->sites, array_column( $rows, 'site' ) );
		foreach ( $rows as $row ) {
			switch_to_blog( $row['site'] );
			$counts = Record::counts();
			restore_current_blog();
			$this->assertSame( $counts['converted'], $row['converted'] );
			$this->assertSame( $counts['skipped'], $row['skipped'] );
			$this->assertSame( $counts['total'] - $counts['converted'] - $counts['skipped'], $row['left'] );
		}
		$this->assertSame( 1, $rows[1]['skipped'] );
	}

	public function test_only_inactive_sites_besides_converted_ones_exit_zero() {
		$this->needs_network();
		switch_to_blog( $this->sites[2] );
		update_option( 'active_plugins', array() );
		restore_current_blog();

		$this->assertNull( $this->run_command( 'convert', array( 'network' => true ) ) );
		$this->assertSame( array( 'Converted 2 sites.' ), WpCli::$successes );
		$this->assertSame( $this->sites[0], get_current_blog_id() );
	}
}
