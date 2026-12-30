<?php
/**
 * Multisite: a sub-site converts, serves and removes only its own images (SPEC §11).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\Formats;
use WP_UnitTestCase;

/**
 * Each test works on a sub-site and checks that the blog the test started on is untouched.
 */
class MultisiteTest extends WP_UnitTestCase {
	use Formats;

	/**
	 * The blog the test starts on.
	 *
	 * @var int
	 */
	private int $site_one = 0;

	/**
	 * The sub-site every test converts, serves and removes on.
	 *
	 * @var int
	 */
	private int $site_two = 0;

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite: run by bin/check --gate (multisite run).' );
		}
		$this->require_format( 'webp' );
		$this->site_one = get_current_blog_id();
		$this->site_two = self::factory()->blog->create();
		BulkRun::register();
		Remover::register();

		// Uploads convert by hand in these tests, so each run starts from a library nothing has converted yet.
		update_option( Settings::OPTION, array( 'on_upload' => false ) );
		delete_option( Jobs::OPTION );
		$this->on_site_two(
			function () {
				update_option( Settings::OPTION, array( 'on_upload' => false ) );
				delete_option( Jobs::OPTION );
			}
		);
	}

	/**
	 * Runs $work on the sub-site and switches back, even when an assertion inside it fails.
	 *
	 * @param callable $work The work to run.
	 * @return mixed What $work returns.
	 */
	private function on_site_two( callable $work ) {
		switch_to_blog( $this->site_two );
		try {
			return $work();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Runs steps of a job on the current blog until it stops.
	 *
	 * @param string $job The job name.
	 */
	private function run_job_to_end( string $job ): void {
		$running = array( 'running', 'cancelling' );
		$i       = 0;
		while ( $i++ < 20 && in_array( Jobs::status( $job )['state'], $running, true ) ) {
			Jobs::run_step( $job );
		}
	}

	public function test_an_upload_on_the_sub_site_writes_copies_into_its_own_uploads_folder() {
		$this->on_site_two(
			function () {
				update_option( Settings::OPTION, array( 'on_upload' => true ) );
				$id     = Attachments::create( 'photo.jpg' );
				$copies = Attachments::copies( $id );

				$this->assertNotSame( array(), $copies, 'The upload hook converts the new image.' );
				$base = (string) wp_upload_dir()['basedir'];
				foreach ( $copies as $copy ) {
					$this->assertStringStartsWith( $base . '/', $copy );
				}
				$this->assertStringContainsString( '/sites/' . $this->site_two . '/', $copies[0] );
				$this->assertNotNull( Record::get( $id ), 'The record is in the sub-site.' );
			}
		);
	}

	public function test_a_sub_site_image_is_wrapped_on_its_front_end_and_the_same_id_on_site_one_is_not() {
		list( $id, $file ) = $this->on_site_two(
			function () {
				$id = Attachments::create( 'photo.jpg' );
				AttachmentConverter::convert( $id );
				$this->go_to( home_url( '/' ) );

				$html = wp_get_attachment_image( $id, 'large' );
				$this->assertSame( 1, substr_count( $html, '<picture>' ) );
				return array( $id, (string) get_post_meta( $id, '_wp_attached_file', true ) );
			}
		);

		// Site one must not hold the sub-site's attachment under this ID, or the check below proves nothing.
		$this->assertTrue(
			null === get_post( $id ) || (string) get_post_meta( $id, '_wp_attached_file', true ) !== $file,
			'Site one has no attachment with the sub-site\'s file under this ID.'
		);
		// Site one has no such image, or another one with this ID. Either way its markup is left alone.
		$this->assertStringNotContainsString( '<picture', wp_get_attachment_image( $id, 'large' ) );
	}

	public function test_a_bulk_run_on_the_sub_site_converts_only_its_own_images() {
		$one = Attachments::create( 'photo.jpg' );
		$two = $this->on_site_two(
			function () {
				return Attachments::create( 'photo.jpg' );
			}
		);

		$this->on_site_two(
			function () use ( $two ) {
				$this->assertIsString( BulkRun::start() );
				$this->run_job_to_end( BulkRun::JOB );

				$this->assertSame( 'done', Jobs::status( BulkRun::JOB )['state'] );
				$this->assertNotSame( array(), Attachments::copies( $two ) );
			}
		);

		$this->assertFalse( get_option( Jobs::OPTION ), 'Site one has no run.' );
		$this->assertNull( Record::get( $one ) );
		$this->assertSame( array(), Attachments::copies( $one ) );
	}

	public function test_remove_all_on_the_sub_site_leaves_site_one_copies_on_disk() {
		$one = Attachments::create( 'photo.jpg' );
		AttachmentConverter::convert( $one );
		$one_copies = Attachments::copies( $one );
		$two        = $this->on_site_two(
			function () {
				$id = Attachments::create( 'photo.jpg' );
				AttachmentConverter::convert( $id );
				return $id;
			}
		);

		$this->on_site_two(
			function () use ( $two ) {
				$this->assertNotSame( array(), Attachments::copies( $two ) );
				Remover::start_all();
				$this->run_job_to_end( Remover::JOB );

				$this->assertSame( array(), Attachments::copies( $two ), 'The sub-site\'s own copies are removed.' );
			}
		);

		$this->assertNotSame( array(), $one_copies );
		foreach ( $one_copies as $copy ) {
			$this->assertFileExists( $copy );
		}
		$this->assertSame( $one_copies, Attachments::copies( $one ) );
	}

	public function test_network_activation_adds_no_table_and_no_site_option() {
		global $wpdb;
		$plugin = plugin_basename( dirname( __DIR__, 2 ) . '/performant-webp-and-avif-converter.php' );

		// set_up() wrote perfconv_settings on this blog, so compare with what was there before, not with nothing.
		$options_before = $this->perfconv_option_names();

		$this->assertNull( activate_plugin( $plugin, '', true, true ), 'Network activation succeeds.' );

		$this->assertSame( $options_before, $this->perfconv_option_names(), 'Activation writes no option.' );
		$this->assertSame( array(), $this->perfconv_network_names(), 'Activation writes no site option.' );
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', '%perfconv%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( array(), $tables );
	}

	/**
	 * Names of this blog's options that start with perfconv_.
	 *
	 * @return string[]
	 */
	private function perfconv_option_names(): array {
		global $wpdb;
		$like = $wpdb->esc_like( 'perfconv_' ) . '%';
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Names of the network's site options that start with perfconv_.
	 *
	 * @return string[]
	 */
	private function perfconv_network_names(): array {
		global $wpdb;
		$like = $wpdb->esc_like( 'perfconv_' ) . '%';
		return $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
