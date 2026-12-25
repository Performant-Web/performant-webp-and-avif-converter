<?php
/**
 * Probe: the run-time test encode (SPEC F1, §7).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use WP_UnitTestCase;

/**
 * Covers Capability\Probe.
 */
class ProbeTest extends WP_UnitTestCase {

	/**
	 * Temp files before the test.
	 *
	 * @var string[]
	 */
	private $before = array();

	/**
	 * Starts each test with no stored result.
	 */
	public function set_up(): void {
		parent::set_up();
		delete_transient( Probe::TRANSIENT );
		$this->before = $this->temp_files();
	}

	/**
	 * Each format matches what the editors say they support.
	 */
	public function test_result_matches_editor_support(): void {
		$result = Probe::result( true );
		foreach ( Probe::FORMATS as $format => $mime ) {
			if ( ! wp_image_editor_supports( array( 'mime_type' => $mime ) ) ) {
				$this->assertFalse( $result[ $format ] );
				continue;
			}
			if ( ! $result[ $format ] ) {
				$this->markTestSkipped( "Host claims {$format} support but cannot encode it: " . $result['causes'][ $format ] );
			}
			$this->assertTrue( $result[ $format ] );
		}
		$this->assertIsInt( $result['tested_at'] );
	}

	/**
	 * A stored result is returned without building an editor.
	 */
	public function test_stored_result_is_not_tested_again(): void {
		Probe::result( true );
		$count = 0;
		add_filter(
			'wp_image_editors',
			function ( $editors ) use ( &$count ) {
				++$count;
				return $editors;
			}
		);
		Probe::result();
		$this->assertSame( 0, $count );
	}

	/**
	 * Fresh tests again.
	 */
	public function test_fresh_tests_again(): void {
		Probe::result( true );
		$count = 0;
		add_filter(
			'wp_image_editors',
			function ( $editors ) use ( &$count ) {
				++$count;
				return $editors;
			}
		);
		Probe::result( true );
		$this->assertGreaterThan( 0, $count );
	}

	/**
	 * An editor that refuses both formats gives two causes and the plain sentence.
	 */
	public function test_refusing_editor(): void {
		add_filter( 'wp_image_editors', fn() => array( get_class( $this->refusing_editor() ) ) );
		$result = Probe::result( true );
		$this->assertFalse( $result['webp'] );
		$this->assertFalse( $result['avif'] );
		$this->assertNotEmpty( $result['causes']['webp'] );
		$this->assertNotEmpty( $result['causes']['avif'] );
		$this->assertSame( 'This server cannot make WebP or AVIF.', Probe::sentence( $result ) );
		$this->assertFalse( Probe::can( 'webp' ) );
	}

	/**
	 * The four sentences.
	 */
	public function test_sentences(): void {
		$cases = array(
			array( true, true, 'This server can make WebP and AVIF.' ),
			array( true, false, 'This server can make WebP. It cannot make AVIF.' ),
			array( false, true, 'This server can make AVIF. It cannot make WebP.' ),
			array( false, false, 'This server cannot make WebP or AVIF.' ),
		);
		foreach ( $cases as $case ) {
			$result = array(
				'webp' => $case[0],
				'avif' => $case[1],
			);
			$this->assertSame( $case[2], Probe::sentence( $result ) );
		}
	}

	/**
	 * No file is left behind.
	 */
	public function test_no_temp_file_left(): void {
		Probe::result( true );
		$after = $this->temp_files();
		$this->assertSame( array(), array_values( array_diff( $after, $this->before ) ) );
	}

	/**
	 * Temp-dir entries.
	 *
	 * @return string[]
	 */
	private function temp_files(): array {
		$files = glob( get_temp_dir() . '*' );
		return false === $files ? array() : $files;
	}

	/**
	 * An editor that supports no mime type.
	 */
	private function refusing_editor(): object {
		require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
		return new class( '' ) extends \WP_Image_Editor {
			public static function test( $args = array() ) {
				return false;
			}
			public static function supports_mime_type( $mime_type ) {
				return false;
			}
			public function load() {
				return true;
			}
			public function save( $destfilename = null, $mime_type = null ) {
				return new \WP_Error( 'no' );
			}
			public function resize( $max_w, $max_h, $crop = false ) {
				return true;
			}
			public function multi_resize( $sizes ) {
				return array();
			}
			public function crop( $src_x, $src_y, $src_w, $src_h, $dst_w = null, $dst_h = null, $src_abs = false ) {
				return true;
			}
			public function rotate( $angle ) {
				return true;
			}
			public function flip( $horz, $vert ) {
				return true;
			}
			public function stream( $mime_type = null ) {
				return true;
			}
		};
	}
}
