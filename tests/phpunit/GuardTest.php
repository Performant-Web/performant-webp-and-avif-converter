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
	 * When raising the image limit lifts a 128M server to unlimited (WP_MAX_MEMORY_LIMIT or the
	 * image_memory_limit filter at -1), the guard still measures against the 128M the server had.
	 */
	public function test_a_raise_to_unlimited_does_not_lift_the_guard() {
		$unlimited = static function () {
			return '-1';
		};
		add_filter( 'image_memory_limit', $unlimited );
		$old = (string) ini_get( 'memory_limit' );
		try {
			ini_set( 'memory_limit', '128M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- The point of the test.
			$reason = Guard::check( Attachments::fixture_path( 'huge-40mp.jpg' ), 'image/jpeg' );
			$photo  = Guard::check( Attachments::fixture_path( 'photo.jpg' ), 'image/jpeg' );
		} finally {
			remove_filter( 'image_memory_limit', $unlimited );
			ini_set( 'memory_limit', $old ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed
		}
		$this->assertSame( 'too_large', $reason );
		$this->assertNull( $photo );
	}

	/**
	 * The limit the guard measures against: the larger finite one of the current and the image limit.
	 */
	public function test_the_limit_the_guard_uses() {
		$this->assertSame( 256 * MB_IN_BYTES, Guard::bounded_limit( 128 * MB_IN_BYTES, 256 * MB_IN_BYTES ) );
		$this->assertSame( 512 * MB_IN_BYTES, Guard::bounded_limit( 512 * MB_IN_BYTES, 256 * MB_IN_BYTES ) );
		$this->assertSame( 128 * MB_IN_BYTES, Guard::bounded_limit( 128 * MB_IN_BYTES, -1 ) );
		$this->assertSame( 128 * MB_IN_BYTES, Guard::bounded_limit( -1, 128 * MB_IN_BYTES ), 'A limit an earlier raise left unlimited does not count.' );
		$this->assertNull( Guard::bounded_limit( -1, -1 ), 'A server with no limit set by its owner has none.' );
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
