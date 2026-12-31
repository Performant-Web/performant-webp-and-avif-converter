<?php
/**
 * Converting never changes an original or its metadata (SPEC §6.1).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Cli\Command;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Lifecycle;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\WpCli;
use WP_UnitTestCase;

if ( ! class_exists( 'WP_CLI', false ) ) {
	require_once __DIR__ . '/Lab/WpCli.php';
	require_once __DIR__ . '/Lab/WpCliUtils.php';
	class_alias( WpCli::class, 'WP_CLI' );
}

/**
 * Covers the originals.
 */
class OriginalsUntouchedTest extends WP_UnitTestCase {

	/**
	 * Fixtures.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function fixtures(): array {
		return array(
			'photo'   => array( 'photo.jpg' ),
			'rotated' => array( 'exif-rotated.jpg' ),
		);
	}

	/**
	 * Runs the check for one fixture.
	 *
	 * @dataProvider fixtures
	 * @param string $fixture Fixture name.
	 */
	public function test_hashes_are_identical( string $fixture ) {
		$id     = Attachments::create( $fixture );
		$before = Attachments::hashes( $id );

		AttachmentConverter::convert( $id );

		$this->assertSame( $before, Attachments::hashes( $id ) );
	}

	public function test_removing_copies_leaves_the_originals_alone() {
		Remover::register();
		$id     = Attachments::create( 'photo.jpg' );
		$before = Attachments::hashes( $id );
		AttachmentConverter::convert( $id );

		Remover::remove( $id );
		$this->assertSame( $before, Attachments::hashes( $id ) );

		AttachmentConverter::convert( $id );
		delete_option( Jobs::OPTION );
		Remover::start_all();
		$i = 0;
		while ( $i++ < 10 && 'running' === Jobs::status( Remover::JOB )['state'] ) {
			Jobs::run_step( Remover::JOB );
		}
		$this->assertSame( $before, Attachments::hashes( $id ) );
	}

	public function test_uninstall_leaves_the_originals_alone() {
		$id     = Attachments::create( 'photo.jpg' );
		$before = Attachments::hashes( $id );
		AttachmentConverter::convert( $id );

		Lifecycle::uninstall();

		$this->assertSame( $before, Attachments::hashes( $id ) );
	}

	public function test_convert_network_leaves_every_sites_originals_alone() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite: run by bin/check --gate (multisite run).' );
		}
		BulkRun::register();
		WpCli::reset();
		$sites = array( get_current_blog_id(), self::factory()->blog->create(), self::factory()->blog->create() );
		$probe = Probe::result();
		$ids   = array();
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			update_option( 'active_plugins', array( plugin_basename( PERFCONV_FILE ) ) );
			set_transient( Probe::TRANSIENT, $probe, HOUR_IN_SECONDS );
			delete_option( Jobs::OPTION );
			$ids[ $site ] = Attachments::create( 'photo.jpg' );
			Remover::remove( $ids[ $site ] );
			restore_current_blog();
		}
		$before = $this->network_hashes( $ids );

		( new Command() )->convert( array(), array( 'network' => true ) );

		$this->assertSame( $before, $this->network_hashes( $ids ) );
	}

	/**
	 * Hashes of every original, per site.
	 *
	 * @param array<int, int> $ids Attachment ID per site ID.
	 * @return array<int, array<string, string>>
	 */
	private function network_hashes( array $ids ): array {
		$out = array();
		foreach ( $ids as $site => $id ) {
			switch_to_blog( $site );
			$out[ $site ] = Attachments::hashes( $id );
			restore_current_blog();
		}
		return $out;
	}
}
