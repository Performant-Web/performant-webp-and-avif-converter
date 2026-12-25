<?php
/**
 * Settings: the one option, its defaults, validation and developer filters (F7, SPEC §9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Settings;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Settings.
 */
class SettingsTest extends WP_UnitTestCase {

	public function tear_down() {
		delete_option( Settings::OPTION );
		remove_all_filters( 'perfconv_formats' );
		remove_all_filters( 'perfconv_quality' );
		parent::tear_down();
	}

	public function test_no_option_gives_the_defaults_and_writes_nothing() {
		$this->assertSame(
			array(
				'on_upload'    => true,
				'webp_quality' => 80,
				'avif_quality' => 60,
				'formats'      => array(
					'webp' => true,
					'avif' => true,
				),
				'keep_data'    => false,
			),
			Settings::get()
		);
		$this->assertFalse( get_option( Settings::OPTION ) );
	}

	public function test_bad_quality_is_refused_and_nothing_is_stored() {
		foreach ( array( 0, 101, 'abc', 50.5 ) as $bad ) {
			$result = Settings::update( array( 'webp_quality' => $bad ) );
			$this->assertInstanceOf( WP_Error::class, $result );
			$this->assertSame( 'perfconv_bad_quality', $result->get_error_code() );
			$this->assertSame( 'Quality must be a whole number from 1 to 100.', $result->get_error_message() );
		}
		$this->assertFalse( get_option( Settings::OPTION ) );
	}

	public function test_valid_update_is_stored_with_autoload_off() {
		$this->assertTrue( Settings::update( array( 'webp_quality' => 50 ) ) );
		$this->assertSame( 50, Settings::get()['webp_quality'] );

		$this->assertArrayNotHasKey( Settings::OPTION, wp_load_alloptions() );
	}

	public function test_update_casts_booleans_and_drops_unknown_keys() {
		Settings::update(
			array(
				'on_upload' => '',
				'keep_data' => 1,
				'bogus'     => 'x',
				'formats'   => array(
					'webp' => 0,
					'avif' => '1',
				),
			)
		);
		$stored = Settings::get();
		$this->assertFalse( $stored['on_upload'] );
		$this->assertTrue( $stored['keep_data'] );
		$this->assertArrayNotHasKey( 'bogus', $stored );
		$this->assertSame(
			array(
				'webp' => false,
				'avif' => true,
			),
			$stored['formats']
		);
	}

	public function test_formats_filter_keeps_only_known_formats() {
		add_filter(
			'perfconv_formats',
			static function () {
				return array( 'webp', 'gif' );
			}
		);
		$this->assertSame( array( 'webp' ), Settings::formats() );
	}

	public function test_formats_are_returned_in_avif_then_webp_order() {
		$this->assertSame( array( 'avif', 'webp' ), Settings::formats() );
	}

	public function test_quality_filter_is_clamped_to_100() {
		add_filter(
			'perfconv_quality',
			static function () {
				return 500;
			}
		);
		$this->assertSame( 100, Settings::quality( 'webp' ) );
	}

	public function test_quality_uses_the_stored_value_per_format() {
		Settings::update( array( 'avif_quality' => 42 ) );
		$this->assertSame( 42, Settings::quality( 'avif' ) );
		$this->assertSame( 80, Settings::quality( 'webp' ) );
	}
}
