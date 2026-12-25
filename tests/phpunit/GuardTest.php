<?php
/**
 * Guard: missing, unsupported, CMYK and too-large files (SPEC §6.6, F3).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\Guard;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers Convert\Guard.
 */
class GuardTest extends WP_UnitTestCase {

	/**
	 * A 40 MP image is refused from its header, without a decode.
	 */
	public function test_huge_image_is_too_large_without_decoding() {
		$path   = Attachments::fixture_path( 'huge-40mp.jpg' );
		$before = memory_get_peak_usage();
		$reason = Guard::check( $path, 'image/jpeg', 64 * MB_IN_BYTES );
		$this->assertSame( 'too_large', $reason );
		$this->assertLessThan( MB_IN_BYTES, memory_get_peak_usage() - $before );
	}

	/**
	 * A normal photo passes.
	 */
	public function test_photo_passes() {
		$this->assertNull( Guard::check( Attachments::fixture_path( 'photo.jpg' ), 'image/jpeg', 64 * MB_IN_BYTES ) );
	}

	/**
	 * CMYK is skipped.
	 */
	public function test_cmyk() {
		$this->assertSame( 'colour_profile', Guard::check( Attachments::fixture_path( 'cmyk.jpg' ), 'image/jpeg' ) );
	}

	/**
	 * A missing path.
	 */
	public function test_missing_file() {
		$this->assertSame( 'missing_file', Guard::check( '/nonexistent/x.jpg', 'image/jpeg' ) );
	}

	/**
	 * Other types are not candidates.
	 */
	public function test_unsupported() {
		$this->assertSame( 'unsupported', Guard::check( Attachments::fixture_path( 'photo.jpg' ), 'image/bmp' ) );
		$this->assertFalse( Guard::is_candidate( 'image/webp' ) );
		$this->assertTrue( Guard::is_candidate( 'image/png' ) );
	}
}
