<?php
/**
 * Large library: the screen's query budget, the memory guard in a real run, the step cap (SPEC §10, §12 P4).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Admin\Screen;
use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\BulkAttachments;
use WP_UnitTestCase;

/**
 * Covers Admin\Screen, Store\Record::counts(), Batch\BulkRun and Core\Jobs on big libraries.
 */
class LargeFixtureTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Jobs::OPTION );
		wp_clear_scheduled_hook( Jobs::HOOK, array( BulkRun::JOB ) );
		BulkRun::register();
	}

	/**
	 * Fakes the probe so the screen and the run do not depend on the server.
	 */
	private function webp_only(): void {
		set_transient(
			Probe::TRANSIENT,
			array(
				'webp'   => true,
				'avif'   => false,
				'causes' => array(),
			)
		);
	}

	public function test_the_screen_stays_within_15_queries_on_10000_attachments() {
		global $wpdb;
		$this->webp_only();
		$ids = BulkAttachments::insert( 10000 );
		BulkAttachments::add_meta( array_slice( $ids, 0, 3000 ), Record::META_RECORD, array( 'sizes' => array() ) );
		BulkAttachments::add_meta( array_slice( $ids, 3000, 500 ), Record::META_SKIP, array( 'reason' => 'animated' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$before = $wpdb->num_queries;
		$count  = Record::counts();
		$this->assertSame( 1, $wpdb->num_queries - $before, 'The counts come from one query.' );
		$this->assertSame(
			array(
				'total'     => 10000,
				'converted' => 3000,
				'skipped'   => 500,
			),
			$count
		);

		wp_cache_flush();
		$before = $wpdb->num_queries;
		ob_start();
		Screen::render();
		ob_end_clean();
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
	}

	public function test_a_run_at_128m_skips_the_40_mp_image_and_finishes() {
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		$photo = Attachments::create( 'photo.jpg' );
		$huge  = BulkAttachments::insert( 1, 'huge-40mp.jpg' )[0]; // No generated sizes: WordPress would decode 40 MP to make them.
		$alpha = Attachments::create( 'alpha.png' );
		foreach ( array( $photo, $huge, $alpha ) as $id ) {
			Record::delete( $id );
			Record::clear_skip( $id );
		}

		// WordPress raises the limit for images; keep it at 128M so the guard sees what a small host sees.
		$cap = static function () {
			return '128M';
		};
		add_filter( 'image_memory_limit', $cap );
		add_filter( 'admin_memory_limit', $cap );
		$old = ini_get( 'memory_limit' );
		try {
			ini_set( 'memory_limit', '128M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- The point of the test.
			$this->assertSame( '128M', ini_get( 'memory_limit' ), 'The limit could not be lowered.' );
			$this->assertIsString( BulkRun::start() );
			$i = 0;
			while ( $i++ < 10 && 'running' === Jobs::status( BulkRun::JOB )['state'] ) {
				Jobs::run_step( BulkRun::JOB );
			}
		} finally {
			remove_filter( 'image_memory_limit', $cap );
			remove_filter( 'admin_memory_limit', $cap );
			ini_set( 'memory_limit', (string) $old ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed
		}

		$this->assertSame( 'done', Jobs::status( BulkRun::JOB )['state'] );
		$this->assertSame( 'too_large', Record::skipped( $huge )['reason'] ?? null, 'record: ' . wp_json_encode( Record::get( $huge ) ) );
		$this->assertNotNull( Record::get( $photo ) );
		$this->assertNotNull( Record::get( $alpha ) );
	}

	public function test_one_step_handles_at_most_50_attachments() {
		$this->webp_only();
		BulkAttachments::insert( 120 );
		// Every one is "already skipped" in a way that still holds, so no encoder is needed and each call is one attachment.
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			Record::skip( (int) $id, 'animated' );
		}

		BulkRun::start();
		Jobs::run_step( BulkRun::JOB );

		$status = Jobs::status( BulkRun::JOB );
		$this->assertSame( 'running', $status['state'] );
		$this->assertLessThanOrEqual( 50, $status['done'] + $status['skipped'] );
		$this->assertGreaterThan( 0, $status['done'] + $status['skipped'] );
	}
}
