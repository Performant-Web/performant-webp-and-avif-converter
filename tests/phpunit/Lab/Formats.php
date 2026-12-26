<?php
/**
 * The format gate for conversion tests: a format this server cannot make fails where the environment requires
 * it, and skips with a named reason everywhere else (SPEC §12).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests\Lab;

use Performant\ImageConversion\Capability\Probe;

/**
 * Use in a WP_UnitTestCase. PERFCONV_REQUIRE_FORMATS (a comma-separated list, set in phpunit.xml.dist) names the
 * formats this environment must encode. The dev image and CI set it, so a missing format fails there instead of
 * passing without being tested.
 */
trait Formats {

	/**
	 * Returns when the server can make the format. Otherwise it fails if PERFCONV_REQUIRE_FORMATS lists the format,
	 * and skips with a message that starts "Format not available on this host:" if it does not.
	 *
	 * @param string $format Format name: 'webp' or 'avif'.
	 */
	protected function require_format( string $format ): void {
		if ( Probe::can( $format ) ) {
			return;
		}
		$causes = Probe::result()['causes'] ?? array();
		$cause  = $causes[ $format ] ?? 'no encoder found';

		$required = array_map( 'trim', explode( ',', (string) getenv( 'PERFCONV_REQUIRE_FORMATS' ) ) );
		if ( in_array( $format, $required, true ) ) {
			$this->fail( "This environment must encode {$format}: {$cause}" );
		}
		$this->markTestSkipped( "Format not available on this host: {$format} ({$cause})" );
	}
}
