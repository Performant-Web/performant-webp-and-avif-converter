<?php
/**
 * The SPEC §12 host edge cases: a read-only uploads folder, and a WP_CONTENT_DIR outside the web root.
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\Formats;
use WP_UnitTestCase;

/**
 * Covers the two host cases in SPEC §12 that EdgeCasesTest does not.
 */
class HostEdgeCasesTest extends WP_UnitTestCase {
	use Formats;

	public function set_up() {
		parent::set_up();
		$this->require_format( 'webp' );
		delete_option( Events::OPTION );
	}

	public function test_a_read_only_uploads_folder_skips_with_a_cause_and_no_fatal() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Running as root: chmod does not stop root from writing, so the read-only case cannot be made here.' );
		}
		$id  = Attachments::create( 'photo.jpg' );
		$dir = dirname( (string) get_attached_file( $id ) );
		Remover::remove( $id );
		Record::clear_skip( $id );
		delete_option( Events::OPTION );

		chmod( $dir, 0555 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- The test makes the folder read-only.
		try {
			$result = AttachmentConverter::convert( $id );
		} finally {
			chmod( $dir, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restores the folder.
		}

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertSame( array(), Attachments::copies( $id ) );
		$this->assertNull( Record::get( $id ) );
		// The reason Converter gives for a failed save, as ConverterTest pins it; the attachment keeps it.
		$this->assertSame( 'write_failed', Record::skipped( $id )['reason'] );
		$this->assertSame( 'write_failed', Events::recent( 1 )[0]['code'] );
	}

	public function test_a_content_dir_outside_the_web_root_gets_copies_and_renders() {
		$base = sys_get_temp_dir() . '/perfconv-outside';
		$url  = 'https://outside.example/perfconv-outside';
		$this->assertStringStartsNotWith( ABSPATH, $base, 'The test folder must lie outside the web root.' );
		$mover = static function ( $dirs ) use ( $base, $url ) {
			$dirs['basedir'] = $base;
			$dirs['path']    = $base . $dirs['subdir'];
			$dirs['baseurl'] = $url;
			$dirs['url']     = $url . $dirs['subdir'];
			return $dirs;
		};
		add_filter( 'upload_dir', $mover );

		try {
			$id = Attachments::create( 'photo.jpg' );
			$this->assertStringStartsWith( $base, (string) get_attached_file( $id ) );
			AttachmentConverter::convert( $id );

			$copies = Attachments::copies( $id );
			$this->assertNotEmpty( $copies );
			foreach ( $copies as $copy ) {
				$this->assertStringStartsWith( $base, $copy );
			}

			$this->go_to( home_url() );
			$html = wp_get_attachment_image( $id, 'full' );
			$this->assertStringContainsString( '<picture', $html );
			$this->assertStringContainsString( $url, $html, 'Copies are served from the filtered base URL.' );

			$this->assertSame( count( $copies ), Remover::remove( $id ) );
			$this->assertSame( array(), Attachments::copies( $id ) );
		} finally {
			remove_filter( 'upload_dir', $mover );
			$this->delete_tree( $base );
		}
	}

	/**
	 * Deletes a folder and everything in it. Only ever called with the test's own folder.
	 *
	 * @param string $dir Absolute path.
	 */
	private function delete_tree( string $dir ): void {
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
				unlink( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removing the test's own temporary folder.
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing the test's own temporary folder.
	}
}
