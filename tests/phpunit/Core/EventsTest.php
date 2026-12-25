<?php
/**
 * Events: retention, row cap and autoload (CORE C6).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests\Core;

use Performant\ImageConversion\Core\Events;
use WP_UnitTestCase;

/**
 * Covers Core\Events.
 */
class EventsTest extends WP_UnitTestCase {

	public function test_1005_writes_keep_the_newest_1000() {
		for ( $i = 1; $i <= 1005; $i++ ) {
			Events::record( 'skip', array( 'object_id' => $i ) );
		}
		$all = Events::recent( 5000 );
		$this->assertCount( 1000, $all );
		$this->assertSame( 1005, $all[0]['object_id'] );
		$this->assertSame( 6, $all[999]['object_id'] );
	}

	public function test_an_entry_from_31_days_ago_is_dropped_on_the_next_write() {
		update_option(
			Events::OPTION,
			array(
				array(
					'time'      => time() - 31 * DAY_IN_SECONDS,
					'type'      => 'skip',
					'code'      => 'old',
					'object_id' => 1,
					'message'   => '',
				),
			),
			false
		);
		Events::failure( 'convert', 'It broke', array( 'code' => 'encode_failed' ) );
		$all = Events::recent();
		$this->assertCount( 1, $all );
		$this->assertSame( 'encode_failed', $all[0]['code'] );
		$this->assertSame( 'It broke', $all[0]['message'] );
	}

	public function test_recent_is_newest_first_by_time() {
		$now = time();
		update_option(
			Events::OPTION,
			array(
				array(
					'time' => $now - 10,
					'type' => 'a',
				),
				array(
					'time' => $now - 50,
					'type' => 'b',
				),
			),
			false
		);
		$this->assertSame( array( 'a', 'b' ), wp_list_pluck( Events::recent(), 'type' ) );
	}

	public function test_the_log_is_not_autoloaded() {
		Events::record( 'skip' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the autoload flag is only in the table.
		$this->assertContains( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Events::OPTION ) ), array( 'no', 'off' ) );
	}
}
