<?php
/**
 * Converter: one copy of one file (SPEC §6, F2).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Convert\Converter;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers Convert\Converter.
 */
class ConverterTest extends WP_UnitTestCase {

	/**
	 * Folder holding this test's copies.
	 *
	 * @var string
	 */
	private $dir;

	/**
	 * Makes a fresh folder.
	 */
	public function set_up() {
		parent::set_up();
		$this->dir = trailingslashit( get_temp_dir() ) . 'perfconv-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->dir );
	}

	/**
	 * Removes the folder.
	 */
	public function tear_down() {
		chmod( $this->dir, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		foreach ( (array) glob( $this->dir . '/*' ) as $file ) {
			wp_delete_file( $file );
		}
		rmdir( $this->dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		parent::tear_down();
	}

	/**
	 * Copies a fixture into the folder.
	 *
	 * @param string $fixture Fixture name.
	 */
	private function source( string $fixture ): string {
		$path = $this->dir . '/' . $fixture;
		copy( Attachments::fixture_path( $fixture ), $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
		return $path;
	}

	/**
	 * Skips when the server cannot encode the format.
	 *
	 * @param string $format Format.
	 */
	private function require_format( string $format ): void {
		if ( ! Probe::can( $format ) ) {
			$this->markTestSkipped( 'This server cannot encode ' . $format . '.' );
		}
	}

	/**
	 * Formats to test.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function formats(): array {
		return array(
			'webp' => array( 'webp' ),
			'avif' => array( 'avif' ),
		);
	}

	/**
	 * A JPEG gives a copy of the right type, and the source is untouched.
	 *
	 * @dataProvider formats
	 * @param string $format Format.
	 */
	public function test_photo_copy( string $format ) {
		$this->require_format( $format );
		$source = $this->source( 'photo.jpg' );
		$hash   = sha1_file( $source );

		$result = Converter::convert( $source, $format, 82 );

		$this->assertSame( 'photo.jpg.' . $format, $result['file'] ?? null );
		$this->assertGreaterThan( 0, $result['bytes'] );
		$size = wp_getimagesize( $source . '.' . $format );
		$this->assertSame( 'image/' . $format, $size['mime'] );
		$this->assertSame( $hash, sha1_file( $source ) );
	}

	/**
	 * Transparency survives.
	 */
	public function test_alpha_is_kept() {
		$this->require_format( 'webp' );
		$source = $this->source( 'alpha.png' );
		$result = Converter::convert( $source, 'webp', 82 );
		$this->assertArrayHasKey( 'file', $result );

		$copy = $source . '.webp';
		if ( class_exists( 'Imagick' ) ) {
			$image = new \Imagick( $copy );
			$alpha = $image->getImagePixelColor( 0, 0 )->getColorValue( \Imagick::COLOR_ALPHA );
			$this->assertLessThan( 1, $alpha );
		} else {
			$gd    = imagecreatefromwebp( $copy );
			$pixel = imagecolorsforindex( $gd, imagecolorat( $gd, 0, 0 ) );
			$this->assertGreaterThan( 0, $pixel['alpha'] );
		}
	}

	/**
	 * An EXIF-rotated photo has its width and height swapped.
	 */
	public function test_exif_rotation_is_applied() {
		$this->require_format( 'webp' );
		$source = $this->source( 'exif-rotated.jpg' );
		$before = wp_getimagesize( $source );
		Converter::convert( $source, 'webp', 82 );
		$after = wp_getimagesize( $source . '.webp' );
		$this->assertSame( $before[0], $after[1] );
		$this->assertSame( $before[1], $after[0] );
	}

	/**
	 * A folder we cannot write to gives write_failed and no file.
	 */
	public function test_read_only_folder() {
		$this->require_format( 'webp' );
		if ( 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Root ignores folder permissions.' );
		}
		$source = $this->source( 'photo.jpg' );
		chmod( $this->dir, 0555 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		$result = Converter::convert( $source, 'webp', 82 );

		$this->assertSame( 'write_failed', $result['skip'] ?? null );
		$this->assertFileDoesNotExist( $source . '.webp' );
	}
}
