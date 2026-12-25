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
}
