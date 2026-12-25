<?php
/**
 * Converting never changes an original or its metadata (SPEC §6.1).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Lifecycle;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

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
}
