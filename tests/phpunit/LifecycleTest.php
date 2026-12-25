<?php
/**
 * Activation, deactivation and uninstall (SPEC §14).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Lifecycle;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers what each lifecycle step writes, keeps and removes.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function test_stored_lists_every_item_section_9_stores() {
		$this->assertSame(
			array(
				'options'         => array( 'perfconv_settings', 'perfconv_run', 'perfconv_log' ),
				'option_prefixes' => array( 'perfconv_lock_' ),
				'transients'      => array( 'perfconv_probe' ),
				'meta'            => array( '_perfconv_record', '_perfconv_skip' ),
			),
			Lifecycle::stored()
		);
	}

	public function test_activation_on_a_fresh_site_writes_no_option_meta_or_schedule() {
		$post_id        = self::factory()->post->create();
		$options_before = array_keys( wp_load_alloptions() );
		$cron_before    = _get_cron_array();

		Lifecycle::activate();

		$this->assertSame( $options_before, array_keys( wp_load_alloptions() ) );
		$this->assertSame( $cron_before, _get_cron_array() );
		foreach ( Lifecycle::stored()['meta'] as $key ) {
			$this->assertSame( '', get_post_meta( $post_id, $key, true ), $key );
		}
	}

	public function test_deactivation_removes_our_scheduled_events_and_keeps_our_data() {
		$post_id = self::factory()->post->create();
		update_option( 'perfconv_settings', array( 'keep_data' => false ) );
		update_option( 'perfconv_run', array( 'cursor' => 5 ) );
		update_post_meta( $post_id, '_perfconv_record', array( 'webp' => true ) );
		wp_schedule_single_event( time() + 600, 'perfconv_run_step', array( 7 ) );
		wp_schedule_single_event( time() + 600, 'someone_elses_hook' );

		Lifecycle::deactivate();

		$hooks = array();
		foreach ( _get_cron_array() as $events ) {
			$hooks = array_merge( $hooks, array_keys( $events ) );
		}
		$this->assertNotContains( 'perfconv_run_step', $hooks );
		$this->assertContains( 'someone_elses_hook', $hooks );
		$this->assertSame( array( 'keep_data' => false ), get_option( 'perfconv_settings' ) );
		$this->assertSame( array( 'cursor' => 5 ), get_option( 'perfconv_run' ) );
		$this->assertSame( array( 'webp' => true ), get_post_meta( $post_id, '_perfconv_record', true ) );
	}

	public function test_uninstall_with_keep_data_off_removes_everything_stored() {
		$this->seed_everything( false );

		Lifecycle::uninstall();

		$this->assert_everything_gone();
	}

	public function test_uninstall_removes_job_locks_by_prefix_and_nothing_else() {
		$this->seed_everything( false );
		add_option( 'perfconv_lock_convert', time() + 30, '', false );
		add_option( 'perfconv_lockout', 'not ours', '', false );
		add_option( 'someone_elses_option', 'theirs', '', false );
		$others = $this->options_not_ours();

		Lifecycle::uninstall();

		$this->assertFalse( get_option( 'perfconv_lock_convert', false ) );
		$this->assertSame( 'not ours', get_option( 'perfconv_lockout' ) );
		$this->assertSame( $others, $this->options_not_ours() );
	}

	public function test_uninstall_with_keep_data_on_leaves_the_job_locks() {
		$this->seed_everything( true );
		add_option( 'perfconv_lock_convert', 123, '', false );

		Lifecycle::uninstall();

		$this->assertSame( '123', (string) get_option( 'perfconv_lock_convert' ) );
	}

	public function test_uninstall_with_keep_data_on_leaves_everything() {
		$post_id = $this->seed_everything( true );

		Lifecycle::uninstall();

		$this->assertSame( true, get_option( 'perfconv_settings' )['keep_data'] );
		$this->assertSame( 'x', get_option( 'perfconv_run' ) );
		$this->assertSame( 'x', get_transient( 'perfconv_probe' ) );
		$this->assertSame( 'x', get_post_meta( $post_id, '_perfconv_record', true ) );
		$this->assertSame( 'x', get_post_meta( $post_id, '_perfconv_skip', true ) );
	}

	public function test_uninstall_clears_each_site_on_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite: run by bin/check --gate (multisite run).' );
		}
		$other_site = self::factory()->blog->create();

		foreach ( array( get_current_blog_id(), $other_site ) as $blog_id ) {
			switch_to_blog( $blog_id );
			$this->seed_everything( false );
			Lifecycle::uninstall();
			$this->assert_everything_gone();
			restore_current_blog();
		}
	}

	public function test_uninstall_removes_the_copies_of_converted_attachments() {
		$ids = $this->converted_pair();

		Lifecycle::uninstall();

		foreach ( $ids as $id ) {
			$this->assertSame( array(), Attachments::copies( $id ) );
			foreach ( Lifecycle::stored()['meta'] as $key ) {
				$this->assertSame( '', get_post_meta( $id, $key, true ), $key );
			}
		}
	}

	public function test_uninstall_with_keep_data_on_leaves_every_copy_and_its_meta() {
		$ids = $this->converted_pair();
		update_option( 'perfconv_settings', array( 'keep_data' => true ) );
		$copies = array_map( array( Attachments::class, 'copies' ), $ids );

		Lifecycle::uninstall();

		$this->assertSame( $copies, array_map( array( Attachments::class, 'copies' ), $ids ) );
		foreach ( $ids as $id ) {
			$this->assertNotNull( Record::get( $id ) );
		}
	}

	public function test_uninstall_removes_a_sub_sites_copies_on_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite: run by bin/check --gate (multisite run).' );
		}
		$other_site = self::factory()->blog->create();
		switch_to_blog( $other_site );
		$ids = $this->converted_pair();

		Lifecycle::uninstall();

		foreach ( $ids as $id ) {
			$this->assertSame( array(), Attachments::copies( $id ) );
			$this->assertNull( Record::get( $id ) );
		}
		restore_current_blog();
	}

	/**
	 * Two converted attachments, each with copies on disk.
	 *
	 * @return int[]
	 */
	private function converted_pair(): array {
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		$ids = array( Attachments::create( 'photo.jpg' ), Attachments::create( 'photo.jpg' ) );
		foreach ( $ids as $id ) {
			AttachmentConverter::convert( $id );
			$this->assertNotSame( array(), Attachments::copies( $id ) );
		}
		return $ids;
	}

	/**
	 * Writes a value for every stored item. Returns the post the meta is on.
	 *
	 * @param bool $keep_data The value of the "keep data" setting.
	 * @return int The post id.
	 */
	private function seed_everything( bool $keep_data ): int {
		$stored  = Lifecycle::stored();
		$post_id = self::factory()->post->create();

		foreach ( $stored['options'] as $option ) {
			update_option( $option, 'x' );
		}
		update_option( 'perfconv_settings', array( 'keep_data' => $keep_data ) );
		set_transient( 'perfconv_probe', 'x', HOUR_IN_SECONDS );
		foreach ( $stored['meta'] as $key ) {
			update_post_meta( $post_id, $key, 'x' );
		}

		return $post_id;
	}

	/**
	 * Every option whose name does not hold perfconv_ (ours, or our transients), with its value.
	 *
	 * @return array<string, mixed>
	 */
	private function options_not_ours(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the test compares the whole table, uncached.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE %s ORDER BY option_name", '%' . $wpdb->esc_like( 'perfconv_' ) . '%' ), ARRAY_A );
		return array_column( $rows, 'option_value', 'option_name' );
	}

	private function assert_everything_gone(): void {
		$stored = Lifecycle::stored();

		foreach ( $stored['options'] as $option ) {
			$this->assertFalse( get_option( $option, false ), $option );
		}
		$this->assertFalse( get_transient( 'perfconv_probe' ) );
		$post_ids = get_posts(
			array(
				'post_type'   => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $post_ids as $post_id ) {
			foreach ( $stored['meta'] as $key ) {
				$this->assertSame( '', get_post_meta( $post_id, $key, true ), $key );
			}
		}
	}
}
