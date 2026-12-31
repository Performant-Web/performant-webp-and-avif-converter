<?php
/**
 * A large network: wp webp-avif convert --network on many sites, measured once (SPEC §15.8).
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
 * Set PERFCONV_LARGE_NETWORK=1 (with WP_MULTISITE=1) to build 200 sites of 50 images and run the command once.
 * PERFCONV_LARGE_NETWORK_SITES and PERFCONV_LARGE_NETWORK_IMAGES change the size; the figures go to stderr.
 * Not part of the normal run: it takes minutes.
 */
class LargeNetworkTest extends WP_UnitTestCase {

	/**
	 * The smallest JPEG in the lab, so the run measures overhead rather than encoding.
	 */
	private const FIXTURE = 'exif-rotated.jpg';

	/**
	 * Number of sites returned by each get_sites() call during the run.
	 *
	 * @var int[]
	 */
	private array $pages = array();

	public function test_convert_network_on_a_large_network_is_measured() {
		if ( ! getenv( 'PERFCONV_LARGE_NETWORK' ) ) {
			$this->markTestSkipped( 'Set PERFCONV_LARGE_NETWORK=1 to measure convert --network on 200 sites (SPEC §15.8).' );
		}
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite: run with WP_MULTISITE=1.' );
		}
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		$sites  = (int) getenv( 'PERFCONV_LARGE_NETWORK_SITES' );
		$sites  = $sites > 0 ? $sites : 200;
		$images = (int) getenv( 'PERFCONV_LARGE_NETWORK_IMAGES' );
		$images = $images > 0 ? $images : 50;
		WpCli::reset();
		BulkRun::register();
		Remover::register();
		$start = get_current_blog_id();

		// One site of the same size, converted alone, is the baseline for the cost of the network walk.
		$this->build( $sites - 1, $images );
		$this->build_site( $start, $images );
		$this->reset_peak();
		( new Command() )->convert( array(), array() );
		$one_site_peak = memory_get_peak_usage( true );
		$this->assertSame( $images, Record::counts()['converted'] );
		$this->reset_site( $start );
		WpCli::reset();

		$longest = 0.0;
		$began   = 0.0;
		add_action(
			'switch_blog',
			static function ( $site, $prev, $context ) use ( &$longest, &$began ) {
				unset( $site, $prev );
				if ( 'switch' === $context ) {
					$began = microtime( true );
				} else {
					$longest = max( $longest, microtime( true ) - $began );
				}
			},
			10,
			3
		);
		add_filter(
			'the_sites',
			function ( $found ) {
				$this->pages[] = count( $found );
				return $found;
			}
		);

		$this->reset_peak();
		$time = microtime( true );
		( new Command() )->convert( array(), array( 'network' => true ) );
		$time = microtime( true ) - $time;
		$peak = memory_get_peak_usage( true );

		$this->assertSame( $start, get_current_blog_id(), 'The starting site is current again.' );
		$this->assertSame( array( sprintf( 'Converted %d sites.', $sites ) ), WpCli::$successes );
		$this->assertNotEmpty( $this->pages );
		$this->assertLessThanOrEqual( 100, max( $this->pages ), 'At most one page of site IDs is held at once.' );
		$this->assertLessThan( 20, $longest, 'No site takes longer than one step of the job (SPEC §10).' );

		fwrite( STDERR, sprintf( "\nconvert --network: %d sites x %d images, %.1f s, peak %.1f MB, one site peak %.1f MB, network walk %.1f MB, longest site %.1f s, pages %s\n", $sites, $images, $time, $peak / 1048576, $one_site_peak / 1048576, ( $peak - $one_site_peak ) / 1048576, $longest, implode( ',', $this->pages ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	}

	/**
	 * Starts the peak count again, so building the fixture is not counted (PHP 8.2+; earlier, the peak is the whole test's).
	 */
	private function reset_peak(): void {
		if ( function_exists( 'memory_reset_peak_usage' ) ) {
			memory_reset_peak_usage();
		}
	}

	/**
	 * Creates the sites, each ready with its images.
	 *
	 * @param int $count  Sites to create.
	 * @param int $images Images per site.
	 */
	private function build( int $count, int $images ): void {
		for ( $i = 0; $i < $count; $i++ ) {
			$id = self::factory()->blog->create();
			$this->build_site( $id, $images );
		}
	}

	/**
	 * Makes one site active with the probe result and its images ready to convert.
	 *
	 * @param int $site   Site ID.
	 * @param int $images Images to add.
	 */
	private function build_site( int $site, int $images ): void {
		$probe = Probe::result();
		switch_to_blog( $site );
		update_option( 'active_plugins', array( plugin_basename( PERFCONV_FILE ) ) );
		set_transient( Probe::TRANSIENT, $probe, HOUR_IN_SECONDS );
		delete_option( Jobs::OPTION );
		for ( $i = 0; $i < $images; $i++ ) {
			$id = Attachments::create( self::FIXTURE );
			Remover::remove( $id );
			Record::clear_skip( $id );
		}
		restore_current_blog();
	}

	/**
	 * Puts a converted site back to unconverted.
	 *
	 * @param int $site Site ID.
	 */
	private function reset_site( int $site ): void {
		switch_to_blog( $site );
		$posts = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $posts as $id ) {
			Remover::remove( (int) $id );
		}
		delete_option( Jobs::OPTION );
		restore_current_blog();
	}
}
