<?php
/**
 * Guard: animated images are never converted (SPEC §6.3).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\Guard;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers the animation checks of Convert\Guard.
 */
class AnimatedTest extends WP_UnitTestCase {

	/**
	 * Animated files give 'animated'.
	 */
	public function test_animated_files() {
		$this->assertSame( 'animated', Guard::check( Attachments::fixture_path( 'animated.gif' ), 'image/gif' ) );
		$this->assertSame( 'animated', Guard::check( Attachments::fixture_path( 'animated.png' ), 'image/png' ) );
		$this->assertTrue( Guard::is_animated( Attachments::fixture_path( 'animated.webp' ), 'image/webp' ) );
	}

	/**
	 * Still images pass.
	 */
	public function test_still_images() {
		$this->assertNull( Guard::check( Attachments::fixture_path( 'photo.jpg' ), 'image/jpeg' ) );
		$this->assertNull( Guard::check( Attachments::fixture_path( 'alpha.png' ), 'image/png' ) );
	}

	/**
	 * A single-frame GIF passes.
	 */
	public function test_single_frame_gif() {
		$path = wp_tempnam( 'single.gif' );
		// A fixed 1-pixel GIF.
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$gif = base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' );
		file_put_contents( $path, $gif );
		// phpcs:enable
		$this->assertNull( Guard::check( $path, 'image/gif' ) );
		wp_delete_file( $path );
	}

	/**
	 * A GIF over 1 MB with two frames is animated, even though the second frame starts past 1 MB.
	 */
	public function test_gif_over_one_megabyte_with_two_frames_is_animated() {
		$path = $this->write_temp( 'big-two.gif', $this->big_gif( 2 ) );
		$this->assertTrue( Guard::is_animated( $path, 'image/gif' ) );
		$this->assertSame( 'animated', Guard::check( $path, 'image/gif' ) );
		wp_delete_file( $path );
	}

	/**
	 * A GIF over 1 MB with one frame is not animated.
	 */
	public function test_gif_over_one_megabyte_with_one_frame_is_not_animated() {
		$path = $this->write_temp( 'big-one.gif', $this->big_gif( 1 ) );
		$this->assertFalse( Guard::is_animated( $path, 'image/gif' ) );
		wp_delete_file( $path );
	}

	/**
	 * A PNG with a 1.1 MB text chunk before acTL is animated.
	 */
	public function test_png_with_large_chunk_before_actl_is_animated() {
		$path = $this->write_temp( 'big-actl.png', $this->png_with_text_before_actl() );
		$this->assertTrue( Guard::is_animated( $path, 'image/png' ) );
		$this->assertSame( 'animated', Guard::check( $path, 'image/png' ) );
		wp_delete_file( $path );
	}

	/**
	 * Writes bytes to a temporary file and returns its path.
	 *
	 * @param string $name  File name.
	 * @param string $bytes Contents.
	 */
	private function write_temp( string $name, string $bytes ): string {
		$path = wp_tempnam( $name );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture in a temp file.
		file_put_contents( $path, $bytes );
		return $path;
	}

	/**
	 * A GIF of about 1.1 MB of comment before the given number of frames.
	 *
	 * @param int $frames Number of image descriptors (1 or 2).
	 */
	private function big_gif( int $frames ): string {
		$gif = 'GIF89a' . pack( 'vvCCC', 1, 1, 0, 0, 0 ) . "\x21\xFE";
		for ( $i = 0; $i < 4500; $i++ ) {
			$gif .= "\xFF" . str_repeat( 'A', 255 );
		}
		$gif .= "\x00";
		for ( $i = 0; $i < $frames; $i++ ) {
			$gif .= ',' . pack( 'vvvvC', 0, 0, 1, 1, 0 ) . "\x02\x01\x4C\x00";
		}
		return $gif . ';';
	}

	/**
	 * A PNG whose text chunk of about 1.1 MB comes before acTL and IDAT.
	 */
	private function png_with_text_before_actl(): string {
		return "\x89PNG\r\n\x1a\n"
			. $this->png_chunk( 'IHDR', pack( 'NNCCCCC', 1, 1, 8, 2, 0, 0, 0 ) )
			. $this->png_chunk( 'tEXt', str_pad( "Comment\0", 1100008, 'A' ) )
			. $this->png_chunk( 'acTL', pack( 'NN', 2, 0 ) )
			. $this->png_chunk( 'IDAT', 'x' )
			. $this->png_chunk( 'IEND', '' );
	}

	/**
	 * One PNG chunk: length, type, data, CRC (not checked by the guard).
	 *
	 * @param string $type Four-letter chunk type.
	 * @param string $data Chunk data.
	 */
	private function png_chunk( string $type, string $data ): string {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', 0 );
	}
}
