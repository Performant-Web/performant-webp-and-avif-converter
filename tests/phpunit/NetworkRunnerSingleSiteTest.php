<?php
/**
 * NetworkRunner: one site at a time, one row each (SPEC F10).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Cli\NetworkRunner;
use WP_UnitTestCase;

/**
 * On a single site the runner does nothing.
 */
class NetworkRunnerSingleSiteTest extends WP_UnitTestCase {

	public function test_single_site_returns_nothing(): void {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single-site run only.' );
		}
		$called = false;
		$rows   = ( new NetworkRunner() )->run(
			'status',
			function () use ( &$called ): array {
				$called = true;
				return array();
			}
		);
		$this->assertSame( array(), $rows );
		$this->assertFalse( $called );
	}
}
