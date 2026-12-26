<?php
/**
 * Cli\Command: wp webp-avif convert, status and remove (SPEC F9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Cli\Command;
use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\WpCli;
use WP_UnitTestCase;

if ( ! class_exists( 'WP_CLI', false ) ) {
	require_once __DIR__ . '/Lab/WpCli.php';
	require_once __DIR__ . '/Lab/WpCliUtils.php';
	class_alias( WpCli::class, 'WP_CLI' );
}

/**
 * Covers Cli\Command with a WP_CLI double.
 */
class CliCommandTest extends WP_UnitTestCase {

	/**
	 * Attachment IDs handed to the converter, in order.
	 *
	 * @var int[]
	 */
	private array $converted = array();

	public function set_up() {
		parent::set_up();
		if ( ! Probe::can( 'webp' ) ) {
			$this->markTestSkipped( 'This server cannot encode webp.' );
		}
		WpCli::reset();
		$this->converted = array();
		delete_option( Jobs::OPTION );
		BulkRun::register();
		Remover::register();
		add_filter(
			'perfconv_should_convert',
			function ( $convert, $id ) {
				$this->converted[] = (int) $id;
				return $convert;
			},
			10,
			2
		);
	}

	/**
	 * Makes $n unconverted images.
	 *
	 * @param int $n How many.
	 * @return int[]
	 */
	private function library( int $n ): array {
		$ids = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$id = Attachments::create( 'photo.jpg' );
			Remover::remove( $id );
			Record::clear_skip( $id );
			$ids[] = $id;
		}
		$this->converted = array();
		return $ids;
	}

	public function test_dry_run_lists_and_changes_nothing() {
		$ids = $this->library( 3 );

		( new Command() )->convert( array(), array( 'dry-run' => true ) );

		$rows = array_filter(
			WpCli::$logs,
			static function ( $line ) {
				return 0 === strpos( $line, 'row ' );
			}
		);
		$this->assertCount( 3, $rows );
		$this->assertSame( array(), get_option( Jobs::OPTION, array() ) );
		foreach ( $ids as $id ) {
			$this->assertNull( Record::get( $id ) );
			$this->assertSame( array(), Attachments::copies( $id ) );
		}
	}

	public function test_convert_gives_every_image_a_record_or_a_skip() {
		$ids = $this->library( 3 );

		( new Command() )->convert();

		foreach ( $ids as $id ) {
			$this->assertTrue( null !== Record::get( $id ) || null !== Record::skipped( $id ) );
		}
		$this->assertCount( 1, WpCli::$successes );
		$this->assertMatchesRegularExpression( '/^\d+ converted, \d+ skipped\.$/', WpCli::$successes[0] );
	}

	public function test_an_interrupted_run_continues_after_its_cursor() {
		$ids = $this->library( 4 );
		Jobs::start( BulkRun::JOB, array( 'total' => 4 ) );
		$option                           = get_option( Jobs::OPTION );
		$option[ BulkRun::JOB ]['cursor'] = $ids[1];
		update_option( Jobs::OPTION, $option );

		( new Command() )->convert();

		$this->assertSame( array( $ids[2], $ids[3] ), $this->converted );
	}

	public function test_remove_of_a_non_attachment_is_an_error_and_removes_nothing() {
		$id = Attachments::create( 'photo.jpg' );
		AttachmentConverter::convert( $id );
		$copies = Attachments::copies( $id );

		try {
			( new Command() )->remove( array( (string) $id, '999999' ) );
			$this->fail( 'Expected an error.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( '999999', $e->getMessage() );
		}

		$this->assertSame( $copies, Attachments::copies( $id ) );
	}

	public function test_remove_all_clears_every_recorded_copy() {
		$id = Attachments::create( 'photo.jpg' );
		AttachmentConverter::convert( $id );
		$this->assertNotNull( Record::get( $id ) );

		( new Command() )->remove(
			array(),
			array(
				'all' => true,
				'yes' => true,
			)
		);

		$this->assertNull( Record::get( $id ) );
		$this->assertSame( array(), Attachments::copies( $id ) );
	}

	public function test_status_json_has_probe_counts_and_runs() {
		( new Command() )->status( array(), array( 'format' => 'json' ) );

		$data = json_decode( end( WpCli::$logs ), true );
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'probe', $data );
		$this->assertArrayHasKey( 'counts', $data );
		$this->assertSame( array( 'convert', 'remove', 'check' ), array_keys( $data['runs'] ) );
	}
}
