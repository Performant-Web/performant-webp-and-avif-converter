<?php
/**
 * SizeCheck: a copy that is not smaller is deleted (SPEC §6.2).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Convert\Converter;
use Performant\ImageConversion\Convert\SizeCheck;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers Convert\SizeCheck.
 */
class SizeCheckTest extends WP_UnitTestCase {

	/**
	 * Copies a fixture into a temp folder.
	 *
	 * @param string $fixture Fixture name.
	 */
	private function temp_copy( string $fixture ): string {
		$path = get_temp_dir() . wp_unique_filename( get_temp_dir(), $fixture );
		copy( Attachments::fixture_path( $fixture ), $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
		return $path;
	}

	/**
	 * A copy larger than the source is deleted.
	 */
	public function test_bigger_copy_is_deleted() {
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode WebP.' );
		}
		$source = $this->temp_copy( 'grows.png' );
		$result = Converter::convert( $source, 'webp', 82 );
		$this->assertArrayHasKey( 'file', $result );
		$this->assertFalse( SizeCheck::keep( $source, $source . '.webp' ) );
		$this->assertFileDoesNotExist( $source . '.webp' );
		$this->assertFileExists( $source );
	}

	/**
	 * A smaller copy is kept.
	 */
	public function test_smaller_copy_is_kept() {
		$source = $this->temp_copy( 'photo.jpg' );
		$copy   = $source . '.webp';
		file_put_contents( $copy, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->assertTrue( SizeCheck::keep( $source, $copy ) );
		$this->assertFileExists( $copy );
	}

	/**
	 * A copy of exactly the same size is not smaller, so it goes.
	 */
	public function test_equal_size_is_deleted() {
		$source = $this->temp_copy( 'photo.jpg' );
		$copy   = $source . '.webp';
		copy( $source, $copy ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
		$this->assertFalse( SizeCheck::keep( $source, $copy ) );
		$this->assertFileDoesNotExist( $copy );
	}
}
