<?php
/**
 * The lab: fixture images and the attachment helper.
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Tests\Lab\Attachments;
use Performant\ImageConversion\Tests\Lab\Formats;
use Performant\ImageConversion\Settings;
use PHPUnit\Framework\AssertionFailedError;
use WP_UnitTestCase;

/**
 * Covers the fixtures and Attachments (SPEC §12).
 */
class LabTest extends WP_UnitTestCase {
	use Formats;

	/**
	 * Uploads here are plain attachments: the upload hook is off so each test converts on purpose.
	 */
	protected function setUp(): void {
		parent::setUp();
		update_option( Settings::OPTION, array( 'on_upload' => false ) );
	}

	/**
	 * Fixture, width, height, mime type.
	 *
	 * @return array<string,array{string,int,int,string}>
	 */
	public static function fixtures(): array {
		return array(
			'photo'        => array( 'photo.jpg', 2000, 1500, 'image/jpeg' ),
			'alpha'        => array( 'alpha.png', 400, 300, 'image/png' ),
			'cmyk'         => array( 'cmyk.jpg', 400, 300, 'image/jpeg' ),
			'exif-rotated' => array( 'exif-rotated.jpg', 300, 200, 'image/jpeg' ),
			'one-pixel'    => array( 'one-pixel.png', 1, 1, 'image/png' ),
			'panorama'     => array( 'panorama.jpg', 6000, 400, 'image/jpeg' ),
			'animated-gif' => array( 'animated.gif', 64, 64, 'image/gif' ),
			'animated-png' => array( 'animated.png', 64, 64, 'image/png' ),
			'animated-web' => array( 'animated.webp', 64, 64, 'image/webp' ),
			'screenshot'   => array( 'screenshot.png', 1200, 700, 'image/png' ),
			'grows'        => array( 'grows.png', 64, 64, 'image/png' ),
			'huge'         => array( 'huge-40mp.jpg', 7746, 5164, 'image/jpeg' ),
			'odd-name'     => array( 'name with spaces +ü.JPG', 120, 80, 'image/jpeg' ),
		);
	}

	/**
	 * Each fixture has its listed size and type.
	 *
	 * @dataProvider fixtures
	 *
	 * @param string $fixture Fixture file.
	 * @param int    $width   Expected width.
	 * @param int    $height  Expected height.
	 * @param string $mime    Expected mime type.
	 */
	public function test_fixture_has_its_listed_size_and_type( string $fixture, int $width, int $height, string $mime ) {
		$info = wp_getimagesize( Attachments::fixture_path( $fixture ) );
		$this->assertIsArray( $info );
		$this->assertSame( $width, $info[0] );
		$this->assertSame( $height, $info[1] );
		$this->assertSame( $mime, $info['mime'] );
	}

	public function test_fixtures_stay_under_two_megabytes() {
		$total = 0;
		foreach ( glob( dirname( __DIR__ ) . '/fixtures/images/*' ) as $file ) {
			$total += filesize( $file );
		}
		$this->assertLessThan( 2 * 1024 * 1024, $total );
	}

	public function test_create_builds_an_attachment_with_wordpress_sizes() {
		$id      = Attachments::create( 'photo.jpg' );
		$sources = Attachments::sources( $id );

		$this->assertGreaterThan( 0, $id );
		foreach ( array( 'original', 'full', 'thumbnail', 'medium', 'large' ) as $key ) {
			$this->assertArrayHasKey( $key, $sources );
			$this->assertFileExists( $sources[ $key ] );
		}
	}

	public function test_hashes_are_identical_when_called_twice() {
		$id = Attachments::create( 'photo.jpg' );

		$first = Attachments::hashes( $id );
		$this->assertArrayHasKey( 'meta', $first );
		$this->assertSame( $first, Attachments::hashes( $id ) );
	}

	public function test_copies_is_empty_for_a_fresh_attachment() {
		$this->assertSame( array(), Attachments::copies( Attachments::create( 'photo.jpg' ) ) );
	}

	public function test_copies_lists_webp_and_avif_next_to_the_sources_sorted() {
		$id      = Attachments::create( 'photo.jpg' );
		$sources = Attachments::sources( $id );
		$b       = $sources['full'] . '.webp';
		$a       = $sources['thumbnail'] . '.avif';
		file_put_contents( $b, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $a, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$expected = array( $a, $b );
		sort( $expected );
		$this->assertSame( $expected, Attachments::copies( $id ) );
	}

	/**
	 * Stores a probe result that says this server cannot make AVIF.
	 */
	private function probe_without_avif(): void {
		set_transient(
			Probe::TRANSIENT,
			array(
				'webp'      => true,
				'avif'      => false,
				'editor'    => 'GD',
				'library'   => 'test',
				'causes'    => array( 'avif' => 'no AVIF encoder' ),
				'tested_at' => time(),
			),
			DAY_IN_SECONDS
		);
	}

	/**
	 * Runs require_format() with PERFCONV_REQUIRE_FORMATS set to $required, then restores the variable.
	 *
	 * @param string $required Value for the variable; '' means unset for this test.
	 * @return \Throwable|null What require_format() threw, or null when it returned.
	 */
	private function run_require_format( string $required ): ?\Throwable {
		$previous = getenv( 'PERFCONV_REQUIRE_FORMATS' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- The test sets the variable the gate reads, then restores it.
		putenv( 'PERFCONV_REQUIRE_FORMATS=' . $required );
		try {
			$this->require_format( 'avif' );
			return null;
		} catch ( \Throwable $thrown ) {
			return $thrown;
		} finally {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the value read above.
			putenv( false === $previous ? 'PERFCONV_REQUIRE_FORMATS' : 'PERFCONV_REQUIRE_FORMATS=' . $previous );
		}
	}

	public function test_a_missing_format_fails_when_the_environment_requires_it() {
		$this->probe_without_avif();

		$thrown = $this->run_require_format( 'webp,avif' );

		$this->assertInstanceOf( AssertionFailedError::class, $thrown );
		$this->assertStringContainsString( 'must encode avif', $thrown->getMessage() );
	}

	public function test_a_missing_format_skips_with_a_named_reason_when_not_required() {
		$this->probe_without_avif();

		$thrown = $this->run_require_format( '' );

		// A skip is also an AssertionFailedError in this PHPUnit, so the message tells the two apart.
		$this->assertNotNull( $thrown );
		$this->assertStringStartsWith( 'Format not available on this host: avif', $thrown->getMessage() );
	}

	public function test_a_format_the_server_can_make_is_not_checked() {
		set_transient(
			Probe::TRANSIENT,
			array(
				'webp'      => true,
				'avif'      => true,
				'editor'    => 'GD',
				'library'   => 'test',
				'causes'    => array(),
				'tested_at' => time(),
			),
			DAY_IN_SECONDS
		);

		$this->assertNull( $this->run_require_format( 'webp,avif' ) );
	}
}
