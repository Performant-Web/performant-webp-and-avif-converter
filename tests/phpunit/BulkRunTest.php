<?php
/**
 * BulkRun: "Convert all" on the job runner (SPEC F3, F4).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers Batch\BulkRun.
 */
class BulkRunTest extends WP_UnitTestCase {

	/**
	 * Attachment IDs handed to the converter, in order.
	 *
	 * @var int[]
	 */
	private array $converted = array();

	public function set_up() {
		parent::set_up();
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		$this->converted = array();
		delete_option( Jobs::OPTION );
		wp_clear_scheduled_hook( Jobs::HOOK, array( BulkRun::JOB ) );
		BulkRun::register();
		add_filter(
			'perfconv_should_convert',
			function ( $convert, $id ) {
				$this->converted[] = (int) $id;
				return $convert;
			},
			10,
			2
		);
	}

	/**
	 * Runs steps until the job stops.
	 */
	private function run_to_end(): void {
		$running = array( 'running', 'cancelling' );
		$i       = 0;
		while ( $i++ < 10 && in_array( Jobs::status( BulkRun::JOB )['state'], $running, true ) ) {
			Jobs::run_step( BulkRun::JOB );
		}
	}

	public function test_a_run_covers_every_image_and_not_the_pdf() {
		$photo = Attachments::create( 'photo.jpg' );
		Attachments::create( 'animated.gif' );
		Attachments::create( 'alpha.png' );
		$done = Attachments::create( 'one-pixel.png' );
		AttachmentConverter::convert( $done );
		// The upload hook converted the others when they were created; this run starts from a library that was not.
		foreach ( array( $photo, $photo + 1, $photo + 2 ) as $id ) {
			Record::delete( $id );
			Record::clear_skip( $id );
		}
		wp_insert_attachment(
			array(
				'post_mime_type' => 'application/pdf',
				'post_title'     => 'doc',
				'post_status'    => 'inherit',
			)
		);
		$this->converted = array();

		$this->assertIsString( BulkRun::start() );
		$this->assertSame( 4, Jobs::status( BulkRun::JOB )['total'] );

		$this->run_to_end();

		$status = Jobs::status( BulkRun::JOB );
		$this->assertSame( 'done', $status['state'] );
		$this->assertSame( 4, $status['done'] + $status['skipped'] );
		$this->assertContains( $photo, $this->converted );
		$this->assertNotContains( $done, $this->converted, 'An already converted image is not converted again.' );
	}

	public function test_a_skip_is_tried_again_only_when_the_file_changed() {
		$same    = Attachments::create( 'animated.gif' );
		$changed = Attachments::create( 'animated.gif' );
		Record::skip( $same, 'animated' );
		Record::skip( $changed, 'animated' );
		$meta                 = get_post_meta( $changed, Record::META_SKIP, true );
		$meta['source_bytes'] = 1;
		update_post_meta( $changed, Record::META_SKIP, $meta );
		$this->converted = array();

		BulkRun::start();
		$this->run_to_end();

		$this->assertNotContains( $same, $this->converted );
		$this->assertContains( $changed, $this->converted );
	}

	public function test_no_format_means_no_job() {
		set_transient(
			Probe::TRANSIENT,
			array(
				'webp' => false,
				'avif' => false,
			)
		);

		$result = BulkRun::start();

		$this->assertWPError( $result );
		$this->assertSame( 'perfconv_no_format', $result->get_error_code() );
		$this->assertSame( 'idle', Jobs::status( BulkRun::JOB )['state'] );
		$this->assertSame( array(), get_option( Jobs::OPTION, array() ) );
	}
}
