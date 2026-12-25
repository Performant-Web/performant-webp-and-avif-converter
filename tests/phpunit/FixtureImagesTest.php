<?php
/**
 * The awkward fixture images convert without a fatal error (SPEC §12).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\Formats;
use WP_UnitTestCase;

/**
 * Covers AttachmentConverter on the fixtures.
 */
class FixtureImagesTest extends WP_UnitTestCase {
	use Formats;

	/**
	 * Fixtures that convert.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function fixtures(): array {
		return array(
			'alpha'    => array( 'alpha.png' ),
			'rotated'  => array( 'exif-rotated.jpg' ),
			'1 pixel'  => array( 'one-pixel.png' ),
			'panorama' => array( 'panorama.jpg' ),
			'name'     => array( 'name with spaces +ü.JPG' ),
		);
	}

	/**
	 * Runs the check for one fixture.
	 *
	 * @dataProvider fixtures
	 * @param string $fixture Fixture name.
	 */
	public function test_fixture_converts_without_a_fatal_error( string $fixture ) {
		$id = Attachments::create( $fixture );

		$result = AttachmentConverter::convert( $id );

		$this->assertContains( $result['status'], array( 'converted', 'skipped', 'not_candidate' ) );
		if ( 'skipped' === $result['status'] ) {
			$this->assertNotSame( 'error', Record::skipped( $id )['reason'] ?? '' );
		}
	}

	public function test_cmyk_is_skipped_for_its_colour_profile() {
		$id = Attachments::create( 'cmyk.jpg' );

		$result = AttachmentConverter::convert( $id );

		if ( 'not_candidate' === $result['status'] ) {
			// Nothing was converted, so the server must lack both formats: skip or fail through the shared gate.
			$this->require_format( 'webp' );
			$this->require_format( 'avif' );
		}
		$this->assertSame( 'skipped', $result['status'] );
		$this->assertSame( 'colour_profile', Record::skipped( $id )['reason'] );
	}
}
