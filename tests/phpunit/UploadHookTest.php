<?php
/**
 * Covers Convert\UploadHook: new uploads are converted once WordPress has made their sizes (SPEC F2, §13).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Upload hook tests.
 */
class UploadHookTest extends WP_UnitTestCase {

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
	 * Turns the automatic conversion on or off for this test.
	 *
	 * @param bool $on Whether on_upload is on.
	 */
	private function set_on_upload( bool $on ): void {
		update_option( Settings::OPTION, array( 'on_upload' => $on ) );
	}

	public function test_author_upload_gets_webp_and_avif_copies_and_a_record() {
		$this->require_format( 'webp' );
		$this->require_format( 'avif' );
		$this->set_on_upload( true );

		$id = Attachments::create( 'photo.jpg' );

		$record = Record::get( $id );
		$this->assertNotNull( $record, 'The upload should leave a record.' );
		$this->assertNotEmpty( Attachments::copies( $id ) );
		$this->assertNull( Record::skipped( $id ) );
	}

	public function test_with_on_upload_off_an_upload_gets_no_copy_and_no_record() {
		$this->set_on_upload( false );

		$id = Attachments::create( 'photo.jpg' );

		$this->assertNull( Record::get( $id ) );
		$this->assertSame( array(), Attachments::copies( $id ) );
	}

	public function test_a_pdf_upload_adds_no_meta() {
		$this->set_on_upload( true );
		$upload = wp_upload_dir();
		wp_mkdir_p( $upload['path'] );
		$path = $upload['path'] . '/' . wp_unique_filename( $upload['path'], 'doc.pdf' );
		file_put_contents( $path, '%PDF-1.4 test' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test file in uploads.
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'application/pdf',
				'post_title'     => 'doc',
				'post_status'    => 'inherit',
			),
			$path
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, run as core runs it.
		apply_filters( 'wp_generate_attachment_metadata', array(), $id, 'create' );

		$this->assertNull( Record::get( $id ) );
		$this->assertNull( Record::skipped( $id ) );
	}

	public function test_the_filter_returns_the_metadata_it_received() {
		$this->set_on_upload( true );
		$id   = Attachments::create( 'one-pixel.png' );
		$meta = array(
			'width'  => 1,
			'height' => 1,
			'file'   => 'one-pixel.png',
			'sizes'  => array(),
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, run as core runs it.
		$out = apply_filters( 'wp_generate_attachment_metadata', $meta, $id, 'create' );

		$this->assertSame( $meta, $out );
	}

	public function test_an_update_context_rebuilds_the_copies() {
		$this->require_format( 'webp' );
		$this->set_on_upload( true );
		$id = Attachments::create( 'photo.jpg' );
		Record::delete( $id );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, run as core runs it.
		apply_filters( 'wp_generate_attachment_metadata', wp_get_attachment_metadata( $id ), $id, 'update' );

		$this->assertNotNull( Record::get( $id ) );
	}
}
