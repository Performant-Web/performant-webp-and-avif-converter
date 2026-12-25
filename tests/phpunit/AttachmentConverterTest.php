<?php
/**
 * AttachmentConverter: one attachment, every size, every format (SPEC F2, §6).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers Convert\AttachmentConverter.
 */
class AttachmentConverterTest extends WP_UnitTestCase {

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

	public function test_photo_gets_every_copy_and_a_record() {
		$this->require_format( 'webp' );
		$this->require_format( 'avif' );
		$id = Attachments::create( 'photo.jpg' );

		$result = AttachmentConverter::convert( $id );

		$this->assertSame( 'converted', $result['status'] );
		$record = Record::get( $id );
		$this->assertNotNull( $record );
		foreach ( Attachments::sources( $id ) as $key => $path ) {
			if ( 'original' === $key && ! isset( $record['sizes']['original'] ) ) {
				continue; // Same file as full.
			}
			$this->assertFileExists( $path . '.webp', $key );
			$this->assertFileExists( $path . '.avif', $key );
			$this->assertGreaterThan( 0, $record['sizes'][ $key ]['copies']['webp']['bytes'], $key );
			$this->assertGreaterThan( 0, $record['sizes'][ $key ]['copies']['avif']['bytes'], $key );
		}
		$this->assertNull( Record::skipped( $id ) );
		$this->assertSame( $result['made'], count( Attachments::copies( $id ) ) );
	}

	public function test_animated_gif_gets_no_copy() {
		$id = Attachments::create( 'animated.gif' );

		$result = AttachmentConverter::convert( $id );

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertSame( array(), Attachments::copies( $id ) );
		$this->assertSame( 'animated', Record::skipped( $id )['reason'] );
		$this->assertNull( Record::get( $id ) );
	}

	public function test_avif_off_makes_only_webp() {
		$this->require_format( 'webp' );
		Settings::update(
			array(
				'formats' => array(
					'webp' => true,
					'avif' => false,
				),
			)
		);
		$id = Attachments::create( 'photo.jpg' );

		AttachmentConverter::convert( $id );

		$copies = Attachments::copies( $id );
		$this->assertNotEmpty( $copies );
		foreach ( $copies as $copy ) {
			$this->assertStringEndsWith( '.webp', $copy );
		}
	}

	public function test_should_convert_false_writes_nothing() {
		add_filter( 'perfconv_should_convert', '__return_false' );
		$id = Attachments::create( 'photo.jpg' );

		$result = AttachmentConverter::convert( $id );

		$this->assertSame( 'not_candidate', $result['status'] );
		$this->assertSame( array(), Attachments::copies( $id ) );
		$this->assertNull( Record::get( $id ) );
		$this->assertNull( Record::skipped( $id ) );
	}

	public function test_pdf_is_not_a_candidate() {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => 'doc.pdf',
				'post_mime_type' => 'application/pdf',
			)
		);

		$result = AttachmentConverter::convert( $id );

		$this->assertSame( 'not_candidate', $result['status'] );
		$this->assertNull( Record::get( $id ) );
		$this->assertNull( Record::skipped( $id ) );
	}

	/**
	 * An attachment that was converted and is then replaced by an animated GIF loses its old record (#26).
	 */
	public function test_animated_replacement_drops_the_old_record() {
		$this->require_format( 'webp' );
		$id = Attachments::create( 'photo.jpg' );
		AttachmentConverter::convert( $id );
		$this->assertNotNull( Record::get( $id ) );

		$upload = wp_upload_dir();
		$dest   = $upload['path'] . '/' . wp_unique_filename( $upload['path'], 'replaced.gif' );
		copy( Attachments::fixture_path( 'animated.gif' ), $dest );
		update_attached_file( $id, $dest );
		wp_update_post(
			array(
				'ID'             => $id,
				'post_mime_type' => 'image/gif',
			)
		);

		$result = AttachmentConverter::convert( $id );

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertNull( Record::get( $id ) );
		$this->assertSame( 'animated', Record::skipped( $id )['reason'] );
	}

	/**
	 * A rebuild that throws half-way drops the old record too, so the original is served until the next run (#26).
	 */
	public function test_failed_rebuild_drops_the_old_record() {
		$this->require_format( 'webp' );
		$id = Attachments::create( 'photo.jpg' );
		AttachmentConverter::convert( $id );
		$this->assertNotNull( Record::get( $id ) );

		add_filter(
			'perfconv_quality',
			static function () {
				throw new \RuntimeException( 'boom' );
			}
		);
		$result = AttachmentConverter::convert( $id );

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertNull( Record::get( $id ) );
		$this->assertSame( 'error', Record::skipped( $id )['reason'] );
	}

	public function test_a_throwing_step_is_stored_as_error() {
		$this->require_format( 'webp' );
		$id = Attachments::create( 'photo.jpg' );
		add_filter(
			'perfconv_quality',
			static function () {
				throw new \RuntimeException( 'boom' );
			}
		);

		$result = AttachmentConverter::convert( $id );

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertSame( 'error', Record::skipped( $id )['reason'] );
		$this->assertSame( 'boom', Record::skipped( $id )['detail'] );
	}
}
