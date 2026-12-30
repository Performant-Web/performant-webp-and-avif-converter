<?php
/**
 * Copy diagnostics (CORE C8).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Admin\Screen;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Core\DiagnosticFacts;
use Performant\ImageConversion\Core\Diagnostics;
use Performant\ImageConversion\Core\Events;
use Performant\ImageConversion\Plugin;
use WP_UnitTestCase;

/**
 * Covers Core\Diagnostics, Core\DiagnosticFacts and the screen's block.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	/**
	 * Output buffer level when the test started.
	 *
	 * @var int
	 */
	private int $ob_level = 0;

	/**
	 * A known probe result.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->ob_level = ob_get_level();
		set_transient(
			Probe::TRANSIENT,
			array(
				'webp'   => true,
				'avif'   => false,
				'causes' => array( 'avif' => 'No image library on this server can encode this format.' ),
			)
		);
	}

	/**
	 * Clears the request flag here, not in each test: wp_die() throws, so a test that
	 * fails early would otherwise leak the flag into the tests after it.
	 */
	protected function tearDown(): void {
		unset( $_GET['diagnostics'] );
		// The refused-editor test throws inside ob_start(); close what it left open.
		while ( ob_get_level() > $this->ob_level ) {
			ob_end_clean();
		}
		parent::tearDown();
	}

	/**
	 * The block.
	 */
	private function text(): string {
		return Diagnostics::text( DiagnosticFacts::sections() );
	}

	public function test_it_holds_the_main_facts() {
		$text = $this->text();
		$home = wp_parse_url( home_url() );
		$this->assertStringContainsString( PERFCONV_VERSION, $text );
		$this->assertStringContainsString( 'This server can make WebP. It cannot make AVIF.', $text );
		$this->assertStringContainsString( 'No image library on this server can encode this format.', $text );
		foreach ( array( 'convert', 'remove', 'check' ) as $job ) {
			$this->assertStringContainsString( $job . ': idle', $text );
		}
		$this->assertStringContainsString( 'Home: ' . $home['scheme'] . '://' . $home['host'] . "\n", $text );
	}

	public function test_nothing_personal_and_paths_are_shortened() {
		self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_email' => 'diag@example.com',
			)
		);
		$base = wp_get_upload_dir()['basedir'];
		Events::failure( 'failure', 'Could not write ' . $base . '/2026/01/a.webp' );
		$text = $this->text();
		$this->assertStringNotContainsString( 'diag@example.com', $text );
		$this->assertStringNotContainsString( $base, $text );
		$this->assertStringContainsString( 'Could not write 2026/01/a.webp', $text );
	}

	public function test_only_the_20_newest_events_appear() {
		for ( $i = 1; $i <= 25; $i++ ) {
			Events::record( 'failure', array( 'message' => 'entry-' . $i . '-end' ) );
		}
		$log = get_option( Events::OPTION );
		foreach ( $log as $n => $entry ) {
			$log[ $n ]['time'] = 1000000 + $n;
		}
		update_option( Events::OPTION, $log, false );
		$text = $this->text();
		$this->assertSame( 20, substr_count( $text, '-end' ) );
		$this->assertStringContainsString( 'entry-25-end', $text );
		$this->assertStringContainsString( 'entry-6-end', $text );
		$this->assertStringNotContainsString( 'entry-5-end', $text );
	}

	public function test_site_health_gets_a_section() {
		$info   = Plugin::debug_information( array() );
		$fields = $info['performant-webp-and-avif-converter']['fields'];
		$this->assertIsArray( $fields );
		$this->assertNotEmpty( $fields );
		// Looked up by label: sanitize_key() drops the space, so the key is not the readable name.
		$values = array_column( $fields, 'value', 'label' );
		$this->assertSame( PERFCONV_VERSION, $values['Settings: Plugin version'] ?? null );
		$uploads = wp_get_upload_dir()['basedir'];
		foreach ( $values as $value ) {
			$this->assertStringNotContainsString( $uploads, (string) $value );
			$this->assertStringNotContainsString( untrailingslashit( ABSPATH ), (string) $value );
		}
	}

	public function test_the_screen_refuses_an_editor() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_GET['diagnostics'] = '1';
		$this->expectException( 'WPDieException' );
		ob_start();
		Screen::render();
	}

	public function test_an_administrator_sees_the_block_in_a_readonly_textarea() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['diagnostics'] = '1';
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<textarea readonly', $html );
		$this->assertStringContainsString( PERFCONV_VERSION, $html );
	}
}
