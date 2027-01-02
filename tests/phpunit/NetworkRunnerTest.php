<?php
/**
 * NetworkRunner: one site at a time, one row each (SPEC F10).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Cli\NetworkRunner;
use Performant\ImageConversion\Core\Events;
use WP_UnitTestCase;

/**
 * Three sites: the starting one and two new ones.
 */
class NetworkRunnerTest extends WP_UnitTestCase {

	/**
	 * Site IDs in ascending order.
	 *
	 * @var int[]
	 */
	private array $ids = array();

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite: run by bin/check --gate (multisite run).' );
		}
		$this->ids = array( get_current_blog_id(), self::factory()->blog->create(), self::factory()->blog->create() );
		sort( $this->ids );
		$this->activate_everywhere();
	}

	/**
	 * Makes the plugin active on every site, and the probe say WebP works.
	 */
	private function activate_everywhere(): void {
		foreach ( $this->ids as $id ) {
			switch_to_blog( $id );
			update_option( 'active_plugins', array( plugin_basename( PERFCONV_FILE ) ) );
			set_transient( Probe::TRANSIENT, $this->probe( true ), HOUR_IN_SECONDS );
			restore_current_blog();
		}
		update_site_option( 'active_sitewide_plugins', array() );
	}

	/**
	 * A stored probe result.
	 *
	 * @param bool $can Whether WebP works.
	 * @return array<string, mixed>
	 */
	private function probe( bool $can ): array {
		return array(
			'webp'      => $can,
			'avif'      => false,
			'editor'    => '',
			'library'   => '',
			'causes'    => array(),
			'tested_at' => time(),
		);
	}

	public function test_visits_each_site_in_id_order(): void {
		$seen = array();
		$rows = ( new NetworkRunner() )->run(
			'convert',
			function ( int $id ) use ( &$seen ): array {
				$seen[] = $id;
				return array( 'done' => 1 );
			}
		);
		$this->assertSame( $this->ids, $seen );
		$this->assertSame( $this->ids, array_column( $rows, 'site_id' ) );
		$this->assertSame( 'converted', $rows[0]['state'] );
		$this->assertSame( 1, $rows[0]['done'] );
	}

	public function test_pages_of_one_still_visit_every_site_once(): void {
		$seen = array();
		( new NetworkRunner( 1 ) )->run(
			'status',
			function ( int $id ) use ( &$seen ): array {
				$seen[] = $id;
				return array();
			}
		);
		$this->assertSame( $this->ids, $seen );
	}

	public function test_inactive_site_is_skipped_and_not_a_failure(): void {
		switch_to_blog( $this->ids[1] );
		update_option( 'active_plugins', array() );
		restore_current_blog();
		$calls = array();
		$rows  = ( new NetworkRunner() )->run(
			'convert',
			function ( int $id ) use ( &$calls ): array {
				$calls[] = $id;
				return array();
			}
		);
		$this->assertSame( 'inactive', $rows[1]['state'] );
		$this->assertFalse( $rows[1]['failed'] );
		$this->assertNotContains( $this->ids[1], $calls );
		switch_to_blog( $this->ids[1] );
		$this->assertFalse( get_option( 'perfconv_log' ) );
		restore_current_blog();
	}

	public function test_site_that_cannot_encode_fails_and_others_run(): void {
		switch_to_blog( $this->ids[1] );
		set_transient( Probe::TRANSIENT, $this->probe( false ), HOUR_IN_SECONDS );
		restore_current_blog();
		$calls = array();
		$rows  = ( new NetworkRunner() )->run(
			'convert',
			function ( int $id ) use ( &$calls ): array {
				$calls[] = $id;
				return array();
			}
		);
		$this->assertSame( 'cannot', $rows[1]['state'] );
		$this->assertTrue( $rows[1]['failed'] );
		$this->assertSame( Probe::sentence( $this->probe( false ) ), $rows[1]['message'] );
		$this->assertSame( array( $this->ids[0], $this->ids[2] ), $calls );
	}

	public function test_remove_mode_runs_where_the_probe_says_no(): void {
		switch_to_blog( $this->ids[1] );
		set_transient( Probe::TRANSIENT, $this->probe( false ), HOUR_IN_SECONDS );
		restore_current_blog();
		$calls = array();
		$rows  = ( new NetworkRunner() )->run(
			'remove',
			function ( int $id ) use ( &$calls ): array {
				$calls[] = $id;
				return array( 'done' => 3 );
			}
		);
		$this->assertSame( $this->ids, $calls );
		$this->assertSame( 'removed', $rows[1]['state'] );
		$this->assertFalse( $rows[1]['failed'] );
		$this->assertSame( 3, $rows[1]['done'] );
	}

	public function test_throwing_callback_is_logged_and_site_restored(): void {
		$start = get_current_blog_id();
		$rows  = ( new NetworkRunner() )->run(
			'convert',
			function ( int $id ): array {
				if ( $id === $this->ids[1] ) {
					throw new \RuntimeException( 'disk on fire' );
				}
				return array( 'done' => 2 );
			}
		);
		$this->assertSame( 'failed', $rows[1]['state'] );
		$this->assertTrue( $rows[1]['failed'] );
		$this->assertSame( 2, $rows[2]['done'] );
		$this->assertSame( $start, get_current_blog_id() );
		switch_to_blog( $this->ids[1] );
		$this->assertSame( 'disk on fire', Events::recent( 1 )[0]['message'] );
		restore_current_blog();
	}
}
