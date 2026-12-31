<?php
/**
 * The SPEC §12 edge cases: empty library, one image, -scaled original, disk full, large srcset, moved upload folder.
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\FailingEditor;
use Performant\ImageConversion\Tests\Lab\Formats;
use WP_UnitTestCase;

/**
 * Edge cases that need no feature of their own.
 */
class EdgeCasesTest extends WP_UnitTestCase {
	use Formats;

	public function set_up() {
		parent::set_up();
		$this->require_format( 'webp' );
		delete_option( Jobs::OPTION );
		delete_option( Events::OPTION );
		wp_clear_scheduled_hook( Jobs::HOOK, array( BulkRun::JOB ) );
		BulkRun::register();
	}

	/**
	 * Runs steps until the job stops.
	 */
	private function run_to_end(): void {
		$i = 0;
		while ( $i++ < 10 && in_array( Jobs::status( BulkRun::JOB )['state'], array( 'running', 'cancelling' ), true ) ) {
			Jobs::run_step( BulkRun::JOB );
		}
	}

	public function test_empty_library_finishes_with_zero_totals() {
		$this->assertIsString( BulkRun::start() );
		$this->run_to_end();

		$status = Jobs::status( BulkRun::JOB );
		$this->assertSame( 'done', $status['state'] );
		$this->assertSame( 0, $status['total'] );
		$this->assertSame( 0, $status['done'] );
		$this->assertSame( 0, $status['skipped'] );
	}

	public function test_a_library_of_one_image() {
		$id = Attachments::create( 'photo.jpg' );
		Record::delete( $id );
		Record::clear_skip( $id );

		BulkRun::start();
		$this->run_to_end();

		$status = Jobs::status( BulkRun::JOB );
		$this->assertSame( 'done', $status['state'] );
		$this->assertSame( 1, $status['done'] );
		$this->assertSame( 0, $status['skipped'] );
	}

	public function test_scaled_original_gets_copies_and_the_pre_scale_file_none() {
		add_filter(
			'big_image_size_threshold',
			static function () {
				return 1000;
			}
		);
		$id   = Attachments::create( 'photo.jpg' );
		$meta = wp_get_attachment_metadata( $id );
		$this->assertNotEmpty( $meta['original_image'], 'The fixture must have been scaled.' );
		$before = Attachments::hashes( $id );

		$result = AttachmentConverter::convert( $id );

		$this->assertSame( 'converted', $result['status'] );
		$sources = Attachments::sources( $id );
		$this->assertNotSame( $sources['original'], $sources['full'] );
		$this->assertStringContainsString( '-scaled', $sources['full'] );
		foreach ( $sources as $key => $path ) {
			if ( 'original' === $key ) {
				$this->assertFileDoesNotExist( $path . '.webp' );
			} else {
				$this->assertFileExists( $path . '.webp', $key );
			}
		}
		$this->assertSame( $before, Attachments::hashes( $id ) );
	}

	public function test_disk_full_leaves_no_partial_copy_and_logs_it() {
		$id = Attachments::create( 'photo.jpg' );
		Remover::remove( $id );
		Record::clear_skip( $id );
		delete_option( Events::OPTION );
		add_filter(
			'wp_image_editors',
			static function () {
				return array( FailingEditor::class );
			}
		);

		$result = AttachmentConverter::convert( $id );

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertSame( array(), Attachments::copies( $id ) );
		$this->assertNull( Record::get( $id ) );
		$this->assertSame( 'write_failed', Record::skipped( $id )['reason'] );
		$this->assertNotEmpty( Events::recent( 5 ) );
		$this->assertSame( 'write_failed', Events::recent( 1 )[0]['code'] );
	}

	public function test_a_large_srcset_lists_every_width_in_the_picture() {
		for ( $i = 1; $i <= 12; $i++ ) {
			add_image_size( 'perfconv_edge_' . $i, 100 + $i * 40, 0 );
		}
		$id = Attachments::create( 'photo.jpg' );
		AttachmentConverter::convert( $id );
		// Sizes are global: leave none behind for the next test.
		for ( $i = 1; $i <= 12; $i++ ) {
			remove_image_size( 'perfconv_edge_' . $i );
		}

		$this->go_to( home_url() );
		$html = wp_get_attachment_image( $id, 'full' );

		$this->assertStringContainsString( '<picture', $html );
		preg_match( '/<img[^>]*srcset="([^"]+)"/', $html, $img_set );
		preg_match( '/<source[^>]*srcset="([^"]+)"/', $html, $src_set );
		$this->assertNotEmpty( $img_set );
		$this->assertNotEmpty( $src_set );
		$widths = static function ( string $set ): array {
			preg_match_all( '/\s(\d+w)/', $set, $m );
			return $m[1];
		};
		$this->assertGreaterThanOrEqual( 12, count( $widths( $img_set[1] ) ) );
		$this->assertSame( $widths( $img_set[1] ), $widths( $src_set[1] ) );
	}

	public function test_a_moved_upload_folder_gets_copies_beside_the_source_and_removal_finds_them() {
		$moved = WP_CONTENT_DIR . '/perfconv-moved-uploads';
		$mover = static function ( $dirs ) use ( $moved ) {
			$dirs['basedir'] = $moved;
			$dirs['path']    = $moved . $dirs['subdir'];
			$dirs['baseurl'] = content_url( 'perfconv-moved-uploads' );
			$dirs['url']     = $dirs['baseurl'] . $dirs['subdir'];
			return $dirs;
		};
		add_filter( 'upload_dir', $mover );

		try {
			$id = Attachments::create( 'photo.jpg' );
			$this->assertStringStartsWith( $moved, (string) get_attached_file( $id ) );
			AttachmentConverter::convert( $id );

			$copies = Attachments::copies( $id );
			$this->assertNotEmpty( $copies );
			foreach ( $copies as $copy ) {
				$this->assertStringStartsWith( $moved, $copy );
				$this->assertFileExists( substr( $copy, 0, (int) strrpos( $copy, '.' ) ) );
			}
			$this->assertSame( count( $copies ), Remover::remove( $id ) );
			$this->assertSame( array(), Attachments::copies( $id ) );
		} finally {
			remove_filter( 'upload_dir', $mover );
			$this->delete_folder( $moved );
		}
	}

	/**
	 * Removes a folder and everything in it. The test leaves nothing on disk for the next run (as Remover's test does).
	 *
	 * @param string $dir Absolute path of the folder to remove.
	 */
	private function delete_folder( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing the test's own temporary folder.
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing the test's own temporary folder.
	}
}
