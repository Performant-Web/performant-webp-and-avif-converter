<?php
/**
 * SkipLog: every skip in the event log, the skipped list and its counts (SPEC F3, F4).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Batch\SkipLog;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers Batch\SkipLog.
 */
class SkipLogTest extends WP_UnitTestCase {

	/**
	 * Makes attachments with a skip reason.
	 *
	 * @param string $reason Reason.
	 * @param int    $n      How many.
	 * @return int[]
	 */
	private function skipped( string $reason, int $n ): array {
		$ids = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$id = self::factory()->attachment->create();
			SkipLog::record( $id, $reason );
			$ids[] = $id;
		}
		return $ids;
	}

	public function test_record_writes_meta_and_event() {
		$id = self::factory()->attachment->create();
		SkipLog::record( $id, 'too_large' );

		$this->assertSame( 'too_large', Record::skipped( $id )['reason'] );
		$event = Events::recent( 1 )[0];
		$this->assertSame( 'skip', $event['type'] );
		$this->assertSame( 'too_large', $event['code'] );
		$this->assertSame( $id, $event['object_id'] );
	}

	public function test_counts_in_one_query() {
		$this->skipped( 'animated', 3 );
		$this->skipped( 'not_smaller', 2 );

		global $wpdb;
		$before = $wpdb->num_queries;
		$counts = SkipLog::counts();
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame(
			array(
				'animated'    => 3,
				'not_smaller' => 2,
			),
			$counts
		);
	}

	public function test_list_pages_by_id() {
		$ids = $this->skipped( 'animated', 3 );
		$this->skipped( 'error', 1 );

		$list = SkipLog::list( 'animated', 1, 2 );
		$this->assertSame( 3, $list['total'] );
		$this->assertSame( array_slice( $ids, 0, 2 ), wp_list_pluck( $list['rows'], 'id' ) );
		$this->assertSame( 'animated', $list['rows'][0]['reason'] );
	}

	public function test_every_reason_has_a_label() {
		foreach ( Record::REASONS as $reason ) {
			$this->assertNotSame( '', SkipLog::text( $reason )['label'], $reason );
		}
	}

	public function test_animated_conversion_writes_the_event() {
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		$id = Attachments::create( 'animated.gif' );
		AttachmentConverter::convert( $id );

		$event = Events::recent( 1 )[0];
		$this->assertSame( 'skip', $event['type'] );
		$this->assertSame( 'animated', $event['code'] );
		$this->assertSame( $id, $event['object_id'] );
	}
}
