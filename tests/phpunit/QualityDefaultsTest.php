<?php
/**
 * Measures the default qualities and what each editor keeps of EXIF and the colour profile (SPEC §15.2, §15.4).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Imagick;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\Formats;
use Performant\ImageConversion\Tests\Lab\Quality;
use WP_UnitTestCase;

/**
 * Set PERFCONV_PRINT_QUALITY=1 to print the table that SPEC §15.2 holds.
 */
class QualityDefaultsTest extends WP_UnitTestCase {
	use Formats;

	const MIN_PSNR = 38.0;
	const PHOTOS   = array( 'photo.jpg', 'panorama.jpg', 'exif-rotated.jpg' );
	const REPORTED = array( 'alpha.png', 'screenshot.png' );

	/**
	 * Editor name, format.
	 *
	 * @return array<string,array{string,string}>
	 */
	public static function combinations(): array {
		$out = array();
		foreach ( array( 'gd', 'imagick' ) as $editor ) {
			foreach ( array( 'webp', 'avif' ) as $format ) {
				$out[ "$editor $format" ] = array( $editor, $format );
			}
		}
		return $out;
	}

	/**
	 * The editor class for a name, or a skip with the reason.
	 *
	 * @param string $name 'gd' or 'imagick'.
	 */
	private function editor( string $name ): string {
		$editors = Quality::editors();
		if ( ! isset( $editors[ $name ] ) ) {
			$this->markTestSkipped( "Editor not available on this host: {$name}" );
		}
		return $editors[ $name ];
	}

	public function test_defaults_are_the_measured_ones() {
		$this->assertSame( 80, Settings::get()['webp_quality'] );
		$this->assertSame( 60, Settings::get()['avif_quality'] );
	}

	/**
	 * At the defaults every photo's copy is smaller than its source and close to it (PSNR at least 38 dB).
	 *
	 * @dataProvider combinations
	 *
	 * @param string $name   Editor name.
	 * @param string $format Format.
	 */
	public function test_default_quality_makes_smaller_copies_close_to_the_source( string $name, string $format ) {
		$this->require_format( $format );
		$editor  = $this->editor( $name );
		$quality = Settings::get()[ $format . '_quality' ];

		foreach ( self::PHOTOS as $file ) {
			$result = Quality::measure( $editor, Attachments::fixture_path( $file ), $format, $quality );
			if ( isset( $result['skip'] ) ) {
				$this->markTestSkipped( "{$file}: {$result['skip']}" );
			}
			$this->assertLessThan( 1.0, $result['ratio'], "$name $format $file is not smaller" );
			$this->assertGreaterThanOrEqual( self::MIN_PSNR, $result['psnr'], "$name $format $file is too far from the source" );
		}
	}

	/**
	 * Prints the §15.2 table when asked, and checks the lowest tested qualities still hold 38 dB.
	 *
	 * @dataProvider combinations
	 *
	 * @param string $name   Editor name.
	 * @param string $format Format.
	 */
	public function test_every_tested_quality_holds_the_floor_on_photos( string $name, string $format ) {
		$this->require_format( $format );
		$editor  = $this->editor( $name );
		$qualies = 'webp' === $format ? array( 70, 75, 80, 85 ) : array( 50, 55, 60, 65, 70 );
		$print   = (bool) getenv( 'PERFCONV_PRINT_QUALITY' );

		foreach ( array_merge( self::PHOTOS, self::REPORTED ) as $file ) {
			foreach ( $qualies as $quality ) {
				$result = Quality::measure( $editor, Attachments::fixture_path( $file ), $format, $quality );
				if ( isset( $result['skip'] ) ) {
					continue;
				}
				if ( $print ) {
					fwrite( STDERR, sprintf( "%s | %s | %s | %d | %d | %.2f | %.1f\n", $name, $file, $format, $quality, $result['bytes'], $result['ratio'], $result['psnr'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
				}
				if ( in_array( $file, self::PHOTOS, true ) ) {
					$this->assertGreaterThanOrEqual( self::MIN_PSNR, $result['psnr'], "$name $format $file q$quality" );
				}
			}
		}
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Core resets the quality when the output type differs from the source; the Converter must still apply the setting.
	 *
	 * @dataProvider combinations
	 *
	 * @param string $name   Editor name.
	 * @param string $format Format.
	 */
	public function test_the_quality_setting_changes_the_copy( string $name, string $format ) {
		$this->require_format( $format );
		$editor = $this->editor( $name );
		$source = Attachments::fixture_path( 'photo.jpg' );
		$low    = Quality::measure( $editor, $source, $format, 20 );
		$high   = Quality::measure( $editor, $source, $format, 90 );
		$this->assertLessThan( $high['bytes'], $low['bytes'] );
	}

	/**
	 * What the copy keeps, per editor and format. GD keeps neither EXIF nor the colour profile; Imagick keeps both.
	 *
	 * @dataProvider combinations
	 *
	 * @param string $name   Editor name.
	 * @param string $format Format.
	 */
	public function test_what_the_copy_keeps_of_exif_and_the_colour_profile( string $name, string $format ) {
		$this->require_format( $format );
		if ( ! extension_loaded( 'imagick' ) ) {
			$this->markTestSkipped( 'Imagick is needed to read the metadata of a copy.' );
		}
		$editor  = $this->editor( $name );
		$profile = '/usr/share/color/icc/ghostscript/srgb.icc';
		if ( ! is_readable( $profile ) ) {
			$this->markTestSkipped( "No ICC profile to embed on this host: {$profile}" );
		}

		$source = wp_tempnam( 'perfconv-icc' ) . '.jpg';
		$image  = new Imagick( Attachments::fixture_path( 'exif-rotated.jpg' ) );
		$image->profileImage( 'icc', (string) file_get_contents( $profile ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$image->writeImage( $source );
		$this->assertSame(
			array(
				'exif' => true,
				'icc'  => true,
			),
			Quality::metadata( $source )
		);

		$copy = Quality::encode( $editor, $source, $format, 80 );
		wp_delete_file( $source );
		$this->assertNotNull( $copy );
		$kept = Quality::metadata( $copy );
		wp_delete_file( $copy );

		$expected = 'imagick' === $name;
		$this->assertSame( $expected, $kept['exif'], 'EXIF kept' );
		$this->assertSame( $expected, $kept['icc'], 'ICC kept' );
	}
}
