<?php
/**
 * A killed request resumes at the next attachment (SPEC F3).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use RuntimeException;
use WP_UnitTestCase;

/**
 * Covers resume of Batch\BulkRun.
 */
class ResumeTest extends WP_UnitTestCase {

	public function test_a_second_step_resumes_at_the_failed_attachment() {
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		delete_option( Jobs::OPTION );
		wp_clear_scheduled_hook( Jobs::HOOK, array( BulkRun::JOB ) );
		BulkRun::register();

		$ids = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$ids[] = Attachments::create( 'photo.jpg' );
		}
		foreach ( $ids as $id ) {
			Record::delete( $id ); // The upload hook converted them already.
		}
		$converted = array();
		add_filter(
			'perfconv_should_convert',
			function ( $convert, $id ) use ( &$converted ) {
				$converted[] = (int) $id;
				return $convert;
			},
			10,
			2
		);
		$fourth = $ids[3];
		$armed  = true;
		add_filter(
			'get_post_metadata',
			function ( $value, $object_id, $key ) use ( &$armed, $fourth ) {
				if ( $armed && Record::META_RECORD === $key && $fourth === (int) $object_id ) {
					$armed = false;
					throw new RuntimeException( 'killed' );
				}
				return $value;
			},
			10,
			3
		);

		BulkRun::start();
		Jobs::run_step( BulkRun::JOB );
		$this->assertSame( array_slice( $ids, 0, 3 ), $converted, 'The first step stops at the 4th.' );
		$this->assertSame( $ids[2], Jobs::status( BulkRun::JOB )['cursor'] );

		Jobs::run_step( BulkRun::JOB );

		$this->assertSame( $ids, $converted, 'Each attachment is converted once, in ID order.' );
		$this->assertSame( 'done', Jobs::status( BulkRun::JOB )['state'] );
	}
}
