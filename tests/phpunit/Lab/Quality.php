<?php
/**
 * The lab: measures a copy's size and how close it is to its source (SPEC §15.2, §15.4).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests\Lab;

use Imagick;
use Performant\ImageConversion\Convert\Converter;

/**
 * Encodes with one named WordPress editor, as Convert\Converter does, and reports numbers.
 */
class Quality {

	/**
	 * The editor classes this host has, by short name.
	 *
	 * @return array<string,string>
	 */
	public static function editors(): array {
		require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-imagick.php';
		$out = array();
		if ( \WP_Image_Editor_GD::test() ) {
			$out['gd'] = 'WP_Image_Editor_GD';
		}
		if ( \WP_Image_Editor_Imagick::test() ) {
			$out['imagick'] = 'WP_Image_Editor_Imagick';
		}
		return $out;
	}

	/**
	 * Makes a copy with the editor and returns its size ratio and PSNR, or a reason it could not.
	 *
	 * @param string $editor  Editor class from editors().
	 * @param string $source  Source image path.
	 * @param string $format  'webp' or 'avif'.
	 * @param int    $quality Quality, 1 to 100.
	 * @return array{ratio?: float, psnr?: float, bytes?: int, skip?: string}
	 */
	public static function measure( string $editor, string $source, string $format, int $quality ): array {
		$copy = self::encode( $editor, $source, $format, $quality );
		if ( null === $copy ) {
			return array( 'skip' => "$editor cannot encode $format" );
		}
		$bytes = (int) filesize( $copy );
		$psnr  = self::psnr( $source, $copy );
		wp_delete_file( $copy );
		if ( null === $psnr ) {
			return array( 'skip' => 'cannot decode the copy to compare it' );
		}
		return array(
			'bytes' => $bytes,
			'ratio' => $bytes / filesize( $source ),
			'psnr'  => $psnr,
		);
	}

	/**
	 * Makes a copy through Convert\Converter with only this editor allowed, and returns its path, or null.
	 * The copy is made from a temporary copy of the source, so the fixture is never written next to.
	 *
	 * @param string $editor  Editor class.
	 * @param string $source  Source path.
	 * @param string $format  'webp' or 'avif'.
	 * @param int    $quality Quality.
	 */
	public static function encode( string $editor, string $source, string $format, int $quality ): ?string {
		$work = wp_tempnam( 'perfconv-q' );
		$tmp  = $work . '.' . pathinfo( $source, PATHINFO_EXTENSION );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- A local fixture into a temp file.
		copy( $source, $tmp );
		wp_delete_file( $work );

		$only = static function () use ( $editor ) {
			return array( $editor );
		};
		add_filter( 'wp_image_editors', $only );
		$made = Converter::convert( $tmp, $format, $quality );
		remove_filter( 'wp_image_editors', $only );
		wp_delete_file( $tmp );

		return isset( $made['file'] ) ? $tmp . '.' . $format : null;
	}

	/**
	 * Whether a copy keeps the EXIF and the ICC profile of a source, read with Imagick.
	 *
	 * @param string $path Image path.
	 * @return array{exif: bool, icc: bool}
	 */
	public static function metadata( string $path ): array {
		$im = new Imagick( $path );
		return array(
			'exif' => array() !== $im->getImageProperties( 'exif:*' ),
			'icc'  => array_key_exists( 'icc', $im->getImageProfiles( 'icc' ) ),
		);
	}

	/**
	 * Peak signal to noise ratio in dB between the source and the copy, both at the copy's size and
	 * no wider than 600 px so a GD loop stays inside memory. Imagick's mean squared error when loaded.
	 *
	 * @param string $source Source path.
	 * @param string $copy   Copy path.
	 */
	public static function psnr( string $source, string $copy ): ?float {
		$mse = extension_loaded( 'imagick' ) ? self::mse_imagick( $source, $copy ) : self::mse_gd( $source, $copy );
		if ( null === $mse ) {
			return null;
		}
		return $mse <= 0 ? 99.0 : round( -10 * log10( $mse ), 1 );
	}

	/**
	 * Normalised (0 to 1) mean squared error by Imagick.
	 *
	 * @param string $source Source path.
	 * @param string $copy   Copy path.
	 */
	private static function mse_imagick( string $source, string $copy ): ?float {
		try {
			$a = new Imagick( $source );
			$a->autoOrient(); // The copy was rotated by the editor.
			$b = new Imagick( $copy );
			// Alpha is flattened on white so a transparent pixel's hidden colour does not count.
			foreach ( array( $a, $b ) as $im ) {
				$im->setImageBackgroundColor( 'white' );
				$im->setImageAlphaChannel( Imagick::ALPHACHANNEL_REMOVE );
				$im->setImageColorspace( Imagick::COLORSPACE_SRGB );
				if ( $im->getImageWidth() > 600 ) {
					$im->resizeImage( 600, 0, Imagick::FILTER_BOX, 1 );
				}
			}
			if ( $a->getImageWidth() !== $b->getImageWidth() || $a->getImageHeight() !== $b->getImageHeight() ) {
				return null;
			}
			$result = $a->compareImages( $b, Imagick::METRIC_MEANSQUAREERROR );
			return (float) $result[1];
		} catch ( \ImagickException $e ) {
			return null;
		}
	}

	/**
	 * Normalised mean squared error by a loop over GD pixels.
	 *
	 * @param string $source Source path.
	 * @param string $copy   Copy path.
	 */
	private static function mse_gd( string $source, string $copy ): ?float {
		$a = self::gd_load( $source );
		$b = self::gd_load( $copy );
		if ( ! $a || ! $b ) {
			return null;
		}
		$w   = min( 600, imagesx( $a ) );
		$a   = imagescale( $a, $w );
		$b   = imagescale( $b, $w );
		$sum = 0.0;
		$n   = 0;
		for ( $y = 0, $h = imagesy( $a ); $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$p    = imagecolorat( $a, $x, $y );
				$q    = imagecolorat( $b, $x, $y );
				$sum += ( ( ( $p >> 16 & 255 ) - ( $q >> 16 & 255 ) ) ** 2 + ( ( $p >> 8 & 255 ) - ( $q >> 8 & 255 ) ) ** 2 + ( ( $p & 255 ) - ( $q & 255 ) ) ** 2 ) / 3;
				++$n;
			}
		}
		return $n ? $sum / $n / 65025 : null;
	}

	/**
	 * A GD image from a file by its extension, or null.
	 *
	 * @param string $path Image path.
	 * @return \GdImage|null
	 */
	private static function gd_load( string $path ) {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$fn  = array(
			'jpg'  => 'imagecreatefromjpeg',
			'png'  => 'imagecreatefrompng',
			'webp' => 'imagecreatefromwebp',
			'avif' => 'imagecreatefromavif',
		)[ $ext ] ?? '';
		if ( ! function_exists( $fn ) ) {
			return null;
		}
		$im = $fn( $path );
		if ( $im ) {
			imagepalettetotruecolor( $im );
			imagealphablending( $im, true );
		}
		return $im ? $im : null;
	}
}
