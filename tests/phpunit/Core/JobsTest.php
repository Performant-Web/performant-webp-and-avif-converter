<?php
/**
 * Jobs: batches, resume, cancel, lock and activation (CORE C5).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests\Core;

use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Lifecycle;
use RuntimeException;
use WP_UnitTestCase;

/**
 * Covers Core\Jobs with a job over 120 integers.
 */
class JobsTest extends WP_UnitTestCase {

	/**
	 * Items the test job has handled, in order.
	 *
	 * @var int[]
	 */
	private array $seen = array();

	/**
	 * Item to throw on once, or 0.
	 *
	 * @var int
	 */
	private int $throw_on = 0;

	/**
	 * Called after each item, to let a test act mid-run.
	 *
	 * @var callable|null
	 */
	private $after_item = null;

	public function set_up() {
		parent::set_up();
		$this->seen       = array();
		$this->throw_on   = 0;
		$this->after_item = null;
		delete_option( Jobs::OPTION );
		wp_clear_scheduled_hook( Jobs::HOOK, array( 'test' ) );
		Jobs::register(
			'test',
			array(
				'batch'      => 50,
				'time_limit' => 20,
				'callback'   => function ( $cursor ) {
					$item = (int) $cursor + 1;
					if ( $item === $this->throw_on ) {
						$this->throw_on = 0;
						throw new RuntimeException( 'boom' );
					}
					$this->seen[] = $item;
					if ( $this->after_item ) {
						( $this->after_item )( $item );
					}
					return array(
						'cursor'   => $item,
						'done'     => 1,
						'skipped'  => 0,
						'finished' => 120 === $item,
					);
				},
			)
		);
	}

	public function test_a_step_handles_the_batch_and_schedules_the_next() {
		Jobs::start( 'test', array( 'total' => 120 ) );
		wp_clear_scheduled_hook( Jobs::HOOK, array( 'test' ) );

		Jobs::run_step( 'test' );

		$this->assertCount( 50, $this->seen );
		$this->assertSame( 'running', Jobs::status( 'test' )['state'] );
		$this->assertSame( 50, Jobs::status( 'test' )['done'] );
		$this->assertNotFalse( wp_next_scheduled( Jobs::HOOK, array( 'test' ) ) );

		Jobs::run_step( 'test' );
		Jobs::run_step( 'test' );
		$this->assertSame( range( 1, 120 ), $this->seen );
		$this->assertSame( 'done', Jobs::status( 'test' )['state'] );
	}

	public function test_a_throw_resumes_at_the_next_item_and_nothing_runs_twice() {
		Jobs::start( 'test' );
		$this->throw_on = 4;

		Jobs::run_step( 'test' );
		$this->assertSame( array( 1, 2, 3 ), $this->seen );
		$this->assertSame( 3, Jobs::status( 'test' )['cursor'] );

		Jobs::run_step( 'test' );
		$this->assertSame( range( 1, 53 ), $this->seen );
	}

	public function test_cancel_stops_after_the_current_item() {
		Jobs::start( 'test' );
		$this->after_item = static function ( $item ) {
			if ( 5 === $item ) {
				Jobs::cancel( 'test' );
			}
		};

		Jobs::run_step( 'test' );

		$this->assertSame( array( 1, 2, 3, 4, 5 ), $this->seen );
		$this->assertSame( 'cancelled', Jobs::status( 'test' )['state'] );
	}

	public function test_a_held_lock_makes_a_second_step_do_nothing() {
		Jobs::start( 'test' );
		add_option( 'perfconv_lock_test', time() + 30, '', false );

		Jobs::run_step( 'test' );
		$this->assertSame( array(), $this->seen );

		update_option( 'perfconv_lock_test', time() - 1, false );
		Jobs::run_step( 'test' );
		$this->assertCount( 50, $this->seen );
		$this->assertFalse( get_option( 'perfconv_lock_test', false ) );
	}

	public function test_activation_schedules_a_running_job_again() {
		Jobs::start( 'test' );
		Lifecycle::deactivate();
		$this->assertFalse( wp_next_scheduled( Jobs::HOOK, array( 'test' ) ) );
		$this->assertSame( 'running', Jobs::status( 'test' )['state'] );

		Lifecycle::activate();
		$this->assertNotFalse( wp_next_scheduled( Jobs::HOOK, array( 'test' ) ) );
	}

	public function test_three_failures_in_a_row_stop_the_job() {
		Jobs::register(
			'bad',
			array(
				'callback' => static function () {
					throw new RuntimeException( 'always' );
				},
			)
		);
		Jobs::start( 'bad' );
		for ( $i = 0; $i < 3; $i++ ) {
			Jobs::run_step( 'bad' );
		}
		$this->assertSame( 'cancelled', Jobs::status( 'bad' )['state'] );
	}

	public function test_the_run_option_is_not_autoloaded() {
		Jobs::start( 'test' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the autoload flag is only in the table.
		$this->assertContains( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Jobs::OPTION ) ), array( 'no', 'off' ) );
	}
}
