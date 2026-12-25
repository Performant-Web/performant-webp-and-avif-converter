<?php
/**
 * Record: the per-attachment record of copies and the skip reason (SPEC §9 component 9, §10).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Settings;
use WP_UnitTestCase;

/**
 * Covers Store\Record.
 */
class RecordTest extends WP_UnitTestCase {

	/**
	 * Uploads here are plain attachments: the upload hook is off so each test converts on purpose.
	 */
	protected function setUp(): void {
		parent::setUp();
		update_option( Settings::OPTION, array( 'on_upload' => false ) );
	}

	/**
	 * A record shaped as SPEC §9 describes: one size with a WebP copy and a skipped AVIF.
	 *
	 * @param string $file Basename of the full-size original.
	 * @return array<string, mixed>
	 */
	private function sample_record( string $file ): array {
		return array(
			'v'       => 1,
			'time'    => 1700000000,
			'quality' => array(
				'webp' => 80,
				'avif' => 60,
			),
			'sizes'   => array(
				'full' => array(
					'file'    => $file,
					'bytes'   => 5000,
					'width'   => 2000,
					'copies'  => array(
						'webp' => array(
							'file'  => $file . '.webp',
							'bytes' => 1200,
						),
					),
					'skipped' => array(
						'avif' => 'not_smaller',
					),
				),
			),
		);
	}

	public function test_save_then_get_returns_the_same_array() {
		$id     = Attachments::create( 'photo.jpg' );
		$record = $this->sample_record( 'photo.jpg' );

		Record::save( $id, $record );

		$this->assertSame( $record, Record::get( $id ) );
	}

	public function test_copies_builds_paths_in_the_attachments_upload_directory() {
		$id     = Attachments::create( 'photo.jpg' );
		$full   = (string) get_attached_file( $id );
		$record = $this->sample_record( basename( $full ) );

		Record::save( $id, $record );

		$this->assertSame(
			array(
				'full' => array(
					'webp' => dirname( $full ) . '/' . basename( $full ) . '.webp',
				),
			),
			Record::copies( $id )
		);
	}

	public function test_attachment_without_a_record_gives_null_and_no_copies() {
		$id = Attachments::create( 'photo.jpg' );

		$this->assertNull( Record::get( $id ) );
		$this->assertSame( array(), Record::copies( $id ) );
	}

	public function test_skip_with_an_unknown_reason_stores_error() {
		$id = Attachments::create( 'photo.jpg' );

		Record::skip( $id, 'made_up_reason', 'why' );

		$skip = Record::skipped( $id );
		$this->assertSame( 'error', $skip['reason'] );
		$this->assertSame( 'why', $skip['detail'] );
	}

	public function test_skip_stores_the_source_size_and_clear_skip_removes_it() {
		$id = Attachments::create( 'photo.jpg' );

		Record::skip( $id, 'animated' );
		$skip = Record::skipped( $id );
		$this->assertSame( 'animated', $skip['reason'] );
		$this->assertSame( (int) filesize( get_attached_file( $id ) ), $skip['source_bytes'] );

		Record::clear_skip( $id );
		$this->assertNull( Record::skipped( $id ) );
	}

	public function test_get_after_priming_the_meta_cache_runs_no_queries() {
		global $wpdb;
		$id = Attachments::create( 'photo.jpg' );
		Record::save( $id, $this->sample_record( 'photo.jpg' ) );

		update_meta_cache( 'post', array( $id ) );
		$before = $wpdb->num_queries;

		Record::get( $id );

		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_counts_runs_one_query_and_ignores_pdfs_and_trash() {
		$converted = Attachments::create( 'photo.jpg' );
		$skipped   = Attachments::create( 'alpha.png' );
		Attachments::create( 'panorama.jpg' );
		$trashed = Attachments::create( 'one-pixel.png' );
		Record::save( $trashed, $this->sample_record( 'one-pixel.png' ) );
		wp_update_post(
			array(
				'ID'          => $trashed,
				'post_status' => 'trash',
			)
		);
		self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		Record::save( $converted, $this->sample_record( 'photo.jpg' ) );
		Record::skip( $skipped, 'not_smaller' );

		global $wpdb;
		$before = $wpdb->num_queries;
		$counts = Record::counts();

		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame(
			array(
				'total'     => 3,
				'converted' => 1,
				'skipped'   => 1,
			),
			$counts
		);
	}
}
