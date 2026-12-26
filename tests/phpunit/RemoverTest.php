<?php
/**
 * Remover: removes only the copies we recorded (SPEC F6, §13).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Lifecycle;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers Files\Remover.
 */
class RemoverTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		delete_option( Jobs::OPTION );
		delete_option( Events::OPTION );
		wp_clear_scheduled_hook( Jobs::HOOK, array( Remover::JOB ) );
		Remover::register();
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

	public function test_remove_takes_one_attachment_and_leaves_the_other() {
		$first  = $this->converted();
		$second = $this->converted();
		$files  = Attachments::copies( $second );

		$this->assertGreaterThan( 0, Remover::remove( $first ) );

		$this->assertSame( array(), Attachments::copies( $first ) );
		$this->assertNull( Record::get( $first ) );
		$this->assertNull( Record::skipped( $first ) );
		$this->assertSame( $files, Attachments::copies( $second ) );
		$this->assertNotNull( Record::get( $second ) );
	}

	public function test_a_doctored_record_deletes_nothing_outside_the_attachment() {
		$id     = $this->converted();
		$record = Record::get( $id );
		$dir    = dirname( (string) get_attached_file( $id ) );
		file_put_contents( dirname( $dir, 3 ) . '/wp-config.php.webp', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$record['sizes']['full']['copies']['webp']['file'] = '../../wp-config.php.webp';
		$record['sizes']['full']['copies']['avif']['file'] = basename( (string) get_attached_file( $id ) );
		Record::save( $id, $record );

		// Clean up in finally: a failing assertion must not leave the file outside uploads behind.
		try {
			Remover::remove( $id );

			$this->assertFileExists( (string) get_attached_file( $id ) );
			$this->assertFileExists( dirname( $dir, 3 ) . '/wp-config.php.webp' );
			$this->assertNotEmpty( array_filter( Events::recent(), static fn( $e ) => 'remove' === $e['type'] ) );
		} finally {
			wp_delete_file( dirname( $dir, 3 ) . '/wp-config.php.webp' );
		}
	}

	public function test_a_file_of_an_attachment_without_a_record_stays() {
		$id    = Attachments::create( 'photo.jpg' );
		$stray = (string) get_attached_file( $id ) . '.webp';
		file_put_contents( $stray, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		Record::delete( $id );

		$this->assertSame( 0, Remover::remove( $id ) );
		$this->assertFileExists( $stray );
	}

	public function test_remove_all_runs_as_a_job() {
		$ids = array( $this->converted(), $this->converted(), $this->converted() );

		Remover::start_all();
		$i = 0;
		while ( $i++ < 10 && 'running' === Jobs::status( Remover::JOB )['state'] ) {
			Jobs::run_step( Remover::JOB );
		}

		$this->assertSame( 'done', Jobs::status( Remover::JOB )['state'] );
		foreach ( $ids as $id ) {
			$this->assertSame( array(), Attachments::copies( $id ) );
			$this->assertNull( Record::get( $id ) );
		}
	}

	public function test_a_rebuild_leaves_no_copy_of_a_dropped_size() {
		$id   = $this->converted();
		$meta = wp_get_attachment_metadata( $id );
		$this->assertArrayHasKey( 'medium', $meta['sizes'] );
		$gone = $meta['sizes']['medium']['file'];
		$this->assertFileExists( dirname( (string) get_attached_file( $id ) ) . '/' . $gone . '.webp' );
		unset( $meta['sizes']['medium'] );
		wp_update_attachment_metadata( $id, $meta );

		AttachmentConverter::convert( $id );

		$this->assertFileDoesNotExist( dirname( (string) get_attached_file( $id ) ) . '/' . $gone . '.webp' );
	}
	public function test_remove_strays_deletes_an_unrecorded_copy_next_to_a_skipped_attachment() {
		$id = Attachments::create( 'photo.jpg' );
		Remover::remove( $id ); // The upload hook may have converted it already.
		$stray = (string) get_attached_file( $id ) . '.webp';
		file_put_contents( $stray, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		Record::skip( $id, 'larger' );

		$this->assertSame( 1, Remover::remove_strays( $id ) );
		$this->assertFileDoesNotExist( $stray );
		$this->assertFileExists( (string) get_attached_file( $id ) );
	}

	public function test_a_stray_next_to_an_attachment_without_our_meta_remains_after_uninstall() {
		$id = Attachments::create( 'photo.jpg' );
		Remover::remove( $id ); // The upload hook may have converted it already.
		$stray = (string) get_attached_file( $id ) . '.webp';
		file_put_contents( $stray, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		Record::clear_skip( $id );
		$this->assertNull( Record::get( $id ) );
		$this->assertNull( Record::skipped( $id ) );

		Lifecycle::uninstall();

		$this->assertFileExists( $stray );
		wp_delete_file( $stray );
	}
}
