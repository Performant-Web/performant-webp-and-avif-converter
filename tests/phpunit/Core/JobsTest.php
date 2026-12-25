<?php
/**
 * Jobs: batches, resume, cancel, lock and activation (CORE C5).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests\Core;

use Performant\ImageConversion\Core\Events;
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
		delete_option( Events::OPTION );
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

		$failures = $this->job_failures();
		$this->assertCount( 1, $failures );
		$this->assertStringContainsString( 'bad', $failures[0]['message'] );
		$this->assertStringContainsString( 'always', $failures[0]['message'] );
		$this->assertStringContainsString( 'cursor', $failures[0]['message'] );
	}

	public function test_two_failures_then_a_success_keep_the_job_running() {
		$throws = 2;
		Jobs::register(
			'flaky',
			array(
				'batch'    => 1,
				'callback' => static function ( $cursor ) use ( &$throws ) {
					if ( $throws > 0 ) {
						--$throws;
						throw new RuntimeException( 'not yet' );
					}
					return array(
						'cursor' => (int) $cursor + 1,
						'done'   => 1,
					);
				},
			)
		);
		Jobs::start( 'flaky' );
		for ( $i = 0; $i < 3; $i++ ) {
			Jobs::run_step( 'flaky' );
		}

		$this->assertSame( 'running', Jobs::status( 'flaky' )['state'] );
		$this->assertSame( 1, Jobs::status( 'flaky' )['done'] );
		$this->assertSame( array(), $this->job_failures() );
	}

	/**
	 * The event log's job failures, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function job_failures(): array {
		return array_values(
			array_filter(
				Events::recent( 1000 ),
				static fn( $entry ) => 'job' === $entry['type']
			)
		);
	}

	public function test_the_run_option_is_not_autoloaded() {
		Jobs::start( 'test' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the autoload flag is only in the table.
		$this->assertContains( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Jobs::OPTION ) ), array( 'no', 'off' ) );
	}
}
