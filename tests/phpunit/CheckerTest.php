<?php
/**
 * Checker: drops recorded copies whose file is gone (SPEC F8, §13).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Files\Checker;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers Files\Checker.
 */
class CheckerTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		delete_option( Jobs::OPTION );
		delete_option( Events::OPTION );
		wp_clear_scheduled_hook( Jobs::HOOK, array( Checker::JOB ) );
		Checker::register();
	}

	/**
	 * A converted attachment.
	 */
	private function converted(): int {
		$id = Attachments::create( 'photo.jpg' );
		AttachmentConverter::convert( $id );
		$this->assertNotSame( array(), Attachments::copies( $id ) );
		return $id;
	}

	/**
	 * Runs the job until it is no longer running, as the scheduler would.
	 */
	private function run_job_to_end(): void {
		$i = 0;
		while ( $i++ < 50 && 'running' === Jobs::status( Checker::JOB )['state'] ) {
			Jobs::run_step( Checker::JOB );
		}
	}

	public function test_a_deleted_copy_is_dropped_and_the_others_kept() {
		$id     = $this->converted();
		$record = Record::get( $id );
		$paths  = Record::copies( $id );

		// Delete one recorded webp copy outside the plugin, and keep the rest.
		$size = null;
		foreach ( $paths as $size_key => $formats ) {
			if ( isset( $formats['webp'] ) ) {
				$size = $size_key;
				break;
			}
		}
		$this->assertNotNull( $size, 'The fixture should have a recorded webp copy.' );
		wp_delete_file( $paths[ $size ]['webp'] );
		$kept = Attachments::copies( $id );

		Checker::start();
		$this->run_job_to_end();

		$after = Record::get( $id );
		$this->assertNotNull( $after );
		$this->assertArrayNotHasKey( 'webp', (array) ( $after['sizes'][ $size ]['copies'] ?? array() ) );
		$remaining = 0;
		foreach ( Record::copies( $id ) as $formats ) {
			$remaining += count( $formats );
		}
		$this->assertSame( count( $kept ), $remaining, 'The other recorded copies stay in the record.' );
		$this->assertNotSame( $record, $after );
		$events = array_filter( Events::recent( 100 ), static fn( $e ) => 'check' === $e['type'] && 'missing_copy' === $e['code'] );
		$this->assertNotEmpty( $events );
	}

	public function test_an_attachment_with_every_copy_deleted_loses_its_record() {
		$id = $this->converted();
		foreach ( Record::copies( $id ) as $formats ) {
			foreach ( $formats as $path ) {
				wp_delete_file( $path );
			}
		}

		Checker::start();
		$this->run_job_to_end();

		$this->assertNull( Record::get( $id ) );
	}

	public function test_the_job_counts_add_up_and_no_file_changes() {
		$ids  = array( $this->converted(), $this->converted() );
		$lost = Record::copies( $ids[0] );
		foreach ( $lost as $formats ) {
			foreach ( $formats as $path ) {
				wp_delete_file( $path );
			}
		}
		$before = $this->hash_uploads();

		Checker::start();
		$this->run_job_to_end();

		$status = Jobs::status( Checker::JOB );
		$this->assertSame( 'done', $status['state'] );
		$this->assertSame( $status['total'], $status['done'] + $status['skipped'] );
		$this->assertSame( $before, $this->hash_uploads(), 'The checker must not change any file.' );
	}

	public function test_an_attachment_with_no_file_path_keeps_its_record_and_is_skipped() {
		$id     = $this->converted();
		$record = Record::get( $id );
		$paths  = Record::copies( $id );
		delete_post_meta( $id, '_wp_attached_file' );

		Checker::start();
		$this->run_job_to_end();

		$this->assertSame( $record, Record::get( $id ), 'A record is never trimmed when the copies cannot be located.' );
		foreach ( $paths as $formats ) {
			foreach ( $formats as $path ) {
				$this->assertFileExists( $path );
			}
		}
		$status = Jobs::status( Checker::JOB );
		$this->assertSame( 1, $status['skipped'] );
		$events = array_values( array_filter( Events::recent( 100 ), static fn( $e ) => 'check' === $e['type'] && (int) ( $e['object_id'] ?? 0 ) === $id ) );
		$this->assertCount( 1, $events );
		$this->assertSame( 'no_source', $events[0]['code'] );
	}

	/**
	 * A hash of every file under uploads, so a change to any file shows.
	 *
	 * @return string[]
	 */
	private function hash_uploads(): array {
		$base  = (string) wp_get_upload_dir()['basedir'];
		$out   = array();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$out[ $file->getPathname() ] = md5_file( $file->getPathname() );
		}
		ksort( $out );
		return $out;
	}
}
