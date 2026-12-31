<?php
/**
 * A site where another plugin maps uploads to WebP with core's image_editor_output_format filter (SPEC §15.7).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Serve\Rewriter;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\Formats;
use WP_UnitTestCase;

/**
 * The attachment stays image/jpeg, but WordPress writes its sub-sizes as .webp.
 */
class OutputFormatTest extends WP_UnitTestCase {

	use Formats;

	/**
	 * The filter callback, kept so tear_down removes exactly it.
	 *
	 * @var callable
	 */
	private $map;

	/**
	 * The attachment under test.
	 *
	 * @var int
	 */
	private int $id = 0;

	public function set_up(): void {
		parent::set_up();
		$this->require_format( 'webp' );
		update_option( Settings::OPTION, array( 'on_upload' => false ) );
		$this->map = static function () {
			return array( 'image/jpeg' => 'image/webp' );
		};
		add_filter( 'image_editor_output_format', $this->map );
		$this->id = Attachments::create( 'photo.jpg' );
	}

	public function tear_down(): void {
		remove_filter( 'image_editor_output_format', $this->map );
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	/**
	 * Absolute paths of the sub-sizes WordPress wrote.
	 *
	 * @return string[]
	 */
	private function size_files(): array {
		$sources = Attachments::sources( $this->id );
		unset( $sources['original'], $sources['full'] );
		return array_values( $sources );
	}

	public function test_the_setup_really_has_webp_sizes_on_a_jpeg_attachment() {
		$this->assertSame( 'image/jpeg', get_post_mime_type( $this->id ) );
		$sizes = $this->size_files();
		$this->assertNotEmpty( $sizes );
		foreach ( $sizes as $path ) {
			$this->assertStringEndsWith( '.webp', $path );
			$this->assertFileExists( $path );
		}
	}

	public function test_no_file_wordpress_wrote_changes() {
		$before = Attachments::hashes( $this->id );
		$result = AttachmentConverter::convert( $this->id );
		$this->assertNotSame( 'not_candidate', $result['status'] );
		$this->assertSame( $before, Attachments::hashes( $this->id ) );
	}

	public function test_no_kept_copy_is_as_large_as_its_source() {
		AttachmentConverter::convert( $this->id );
		foreach ( Attachments::sources( $this->id ) as $path ) {
			foreach ( array( '.webp', '.avif' ) as $suffix ) {
				if ( file_exists( $path . $suffix ) ) {
					$this->assertLessThan( filesize( $path ), filesize( $path . $suffix ), basename( $path . $suffix ) );
				}
			}
		}
		// A WebP source never keeps a .webp.webp copy that is not smaller.
		foreach ( $this->size_files() as $path ) {
			if ( file_exists( $path . '.webp' ) ) {
				$this->assertLessThan( filesize( $path ), filesize( $path . '.webp' ) );
			}
		}
	}

	public function test_every_size_has_a_copy_or_a_skip_reason() {
		AttachmentConverter::convert( $this->id );
		$record = Record::get( $this->id );
		$this->assertIsArray( $record, 'A record is expected: the full size is a JPEG.' );
		$this->assertNotEmpty( $record['sizes'] );
		foreach ( $record['sizes'] as $key => $data ) {
			$this->assertTrue( ! empty( $data['copies'] ) || ! empty( $data['skipped'] ), "Size {$key} has neither a copy nor a skip reason." );
		}
	}

	public function test_the_picture_lists_only_files_that_exist_and_the_img_is_unchanged() {
		AttachmentConverter::convert( $this->id );
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );

		$with = wp_get_attachment_image( $this->id, 'large' );

		remove_filter( 'wp_get_attachment_image', array( Rewriter::class, 'filter_attachment_image' ), 10 );
		remove_filter( 'wp_content_img_tag', array( Rewriter::class, 'filter_content_img' ), 10 );
		$without = wp_get_attachment_image( $this->id, 'large' );
		Rewriter::register();

		$this->assertStringContainsString( '<picture>', $with );
		$this->assertStringContainsString( $without, $with, 'The inner <img> must be unchanged.' );

		preg_match_all( '#<source\b[^>]*\ssrcset="([^"]+)"#', $with, $sets );
		$this->assertNotEmpty( $sets[1] );
		$upload = wp_get_upload_dir();
		foreach ( $sets[1] as $set ) {
			foreach ( explode( ',', $set ) as $candidate ) {
				$url  = preg_split( '/\s+/', trim( $candidate ) )[0];
				$path = $upload['basedir'] . substr( $url, strlen( $upload['baseurl'] ) );
				$this->assertSame( 0, strpos( $url, $upload['baseurl'] ), $url );
				$this->assertFileExists( $path, "Listed but missing: {$url}" );
			}
		}
	}
}
