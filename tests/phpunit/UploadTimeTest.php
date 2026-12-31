<?php
/**
 * Measures what the upload hook adds to an upload of a 12 MP image, for the release measure (SPEC §10, Upload row).
 *
 * Prints one line; asserts no time threshold, because SPEC §10 says the time is judged at release, not as a PR gate.
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\UploadHook;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\Formats;
use WP_Image_Editor_Imagick;
use WP_UnitTestCase;

/**
 * Upload time with and without the upload hook, on a 12 MP JPEG.
 *
 * @group perf
 */
class UploadTimeTest extends WP_UnitTestCase {
	use Formats;

	const WIDTH         = 4000;
	const HEIGHT        = 3000;
	const MEGAPIXELS    = 12;
	const PAIRS         = 3;
	const HOOK_PRIORITY = 20;

	/**
	 * Path of the generated JPEG, removed when the test ends.
	 *
	 * @var string|null
	 */
	private $fixture = null;

	public function test_upload_time_per_megapixel_on_a_12_mp_image() {
		$this->require_format( 'webp' );
		update_option( Settings::OPTION, array( 'on_upload' => true ) );

		$added = array();
		$last  = 0;
		try {
			$source = $this->make_fixture();
			for ( $i = 0; $i < self::PAIRS; $i++ ) {
				$pair    = $this->measure_pair( $source );
				$added[] = $pair['added'];
				$last    = $pair['id'];
			}
		} finally {
			UploadHook::register();
			$this->remove_fixture();
		}

		$this->assertFileDoesNotExist( (string) $this->fixture, 'The generated fixture must be removed.' );
		$this->assertTrue(
			null !== Record::get( $last ) || null !== Record::skipped( $last ),
			'The upload with the hook should leave a record or a skip reason.'
		);

		sort( $added );
		$median = $added[ intdiv( count( $added ), 2 ) ];
		$this->report_line( $median, $last );
	}

	/**
	 * One upload without the hook, then one with it, of the same file. Returns the added time and the second ID.
	 *
	 * @param string $source Path of the source JPEG.
	 * @return array{added: float, id: int}
	 */
	private function measure_pair( string $source ): array {
		$this->set_hook( false );
		list( $id_without, $dest_without ) = $this->upload( $source );
		$without                           = $this->timed_metadata( $id_without, $dest_without );

		$this->set_hook( true );
		list( $id_with, $dest_with ) = $this->upload( $source );
		$with                        = $this->timed_metadata( $id_with, $dest_with );

		return array(
			'added' => $with - $without,
			'id'    => $id_with,
		);
	}

	/**
	 * Adds or removes the plugin's upload hook, exactly as Plugin registers it.
	 *
	 * @param bool $on Whether the hook is registered.
	 */
	private function set_hook( bool $on ): void {
		if ( $on ) {
			UploadHook::register();
			return;
		}
		remove_filter( 'wp_generate_attachment_metadata', array( UploadHook::class, 'on_metadata' ), self::HOOK_PRIORITY );
	}

	/**
	 * Copies the source into uploads and inserts the attachment, without generating its metadata yet.
	 *
	 * @param string $source Path of the source JPEG.
	 * @return array{0: int, 1: string} The attachment ID and the copy's path.
	 */
	private function upload( string $source ): array {
		$upload = wp_upload_dir();
		wp_mkdir_p( $upload['path'] );
		$dest = $upload['path'] . '/' . wp_unique_filename( $upload['path'], 'perfconv-12mp.jpg' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- A generated test image into uploads.
		if ( ! copy( $source, $dest ) ) {
			$this->fail( 'Could not copy the generated image into uploads.' );
		}

		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'perfconv-12mp',
				'post_status'    => 'inherit',
			),
			$dest
		);
		$this->assertIsInt( $id, 'The attachment should be inserted.' );
		return array( (int) $id, $dest );
	}

	/**
	 * Times wp_generate_attachment_metadata(), which runs the upload hook in the same request.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $dest Path of the copy.
	 * @return float Milliseconds.
	 */
	private function timed_metadata( int $id, string $dest ): float {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$start = microtime( true );
		$meta  = wp_generate_attachment_metadata( $id, $dest );
		$ms    = ( microtime( true ) - $start ) * 1000;

		wp_update_attachment_metadata( $id, $meta );
		return $ms;
	}

	/**
	 * Writes a 4000 × 3000 JPEG with noise, so it does not compress to nothing. Imagick when loaded, else GD.
	 *
	 * @return string Path of the file, in the system temp folder.
	 */
	private function make_fixture(): string {
		$path = sys_get_temp_dir() . '/perfconv-12mp-' . uniqid( '', true ) . '.jpg';

		if ( class_exists( '\Imagick' ) ) {
			$image = new \Imagick();
			$image->newPseudoImage( self::WIDTH, self::HEIGHT, 'plasma:fractal' );
			$image->setImageCompressionQuality( 90 );
			$image->writeImage( 'jpeg:' . $path );
			$image->clear();
		} elseif ( function_exists( 'imagecreatetruecolor' ) ) {
			$this->write_gd_fixture( $path );
		} else {
			$this->markTestSkipped( 'Neither Imagick nor GD is loaded, so no 12 MP image can be made.' );
		}

		$this->fixture = $path;
		return $path;
	}

	/**
	 * GD path of make_fixture(): a gradient with per-pixel noise.
	 *
	 * @param string $path Destination file.
	 */
	private function write_gd_fixture( string $path ): void {
		$image = imagecreatetruecolor( self::WIDTH, self::HEIGHT );
		for ( $y = 0; $y < self::HEIGHT; $y++ ) {
			for ( $x = 0; $x < self::WIDTH; $x++ ) {
				$r = ( $x * 255 ) / self::WIDTH + wp_rand( 0, 40 );
				$g = ( $y * 255 ) / self::HEIGHT + wp_rand( 0, 40 );
				$b = wp_rand( 0, 255 );
				imagesetpixel( $image, $x, $y, ( min( $r, 255 ) << 16 ) | ( min( $g, 255 ) << 8 ) | $b );
			}
		}
		imagejpeg( $image, $path, 90 );
		imagedestroy( $image );
	}

	/**
	 * Deletes the generated JPEG, if it still exists.
	 */
	private function remove_fixture(): void {
		if ( null !== $this->fixture && file_exists( $this->fixture ) ) {
			wp_delete_file( $this->fixture );
		}
	}

	/**
	 * Removes the generated JPEG even when the test fails before its own cleanup.
	 */
	public function tear_down() {
		$this->remove_fixture();
		parent::tear_down();
	}

	/**
	 * Writes the one line the release measure reads, to STDERR so PHPUnit does not count it as test output.
	 *
	 * @param float $added Median added milliseconds for the 12 MP upload.
	 * @param int   $id    The attachment ID of the last upload with the hook.
	 */
	private function report_line( float $added, int $id ): void {
		$editor = wp_get_image_editor( (string) get_attached_file( $id ) );
		$name   = is_wp_error( $editor ) ? 'none' : ( $editor instanceof WP_Image_Editor_Imagick ? 'Imagick' : 'GD' );

		$formats = array_unique(
			array_map(
				static function ( string $copy ): string {
					return pathinfo( $copy, PATHINFO_EXTENSION );
				},
				Attachments::copies( $id )
			)
		);
		$list    = empty( $formats ) ? 'none' : implode( ',', $formats );

		$skip    = Record::skipped( $id );
		$guarded = null !== $skip && 'too_large' === ( $skip['reason'] ?? null );

		$line = sprintf(
			'upload: +%d ms (%.1f ms/MP), editor %s, formats %s',
			(int) round( $added ),
			$added / self::MEGAPIXELS,
			$name,
			$list
		);
		if ( $guarded ) {
			$line .= ' (skipped by the memory guard)';
		}
		fwrite( STDERR, $line . PHP_EOL ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The release measure reads this line.
	}
}
