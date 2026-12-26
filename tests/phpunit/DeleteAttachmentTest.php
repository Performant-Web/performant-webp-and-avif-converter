<?php
/**
 * Deleting an attachment removes its converted files (SPEC §7).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\Formats;
use WP_UnitTestCase;

/**
 * Covers the delete_attachment hook.
 */
class DeleteAttachmentTest extends WP_UnitTestCase {
	use Formats;

	public function test_deleting_leaves_no_converted_file() {
		$this->require_format( 'webp' );
		Remover::register();
		$id = Attachments::create( 'photo.jpg' );
		AttachmentConverter::convert( $id );
		$files = Attachments::copies( $id );
		$this->assertNotSame( array(), $files );

		wp_delete_attachment( $id, true );

		foreach ( $files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
	}
}
