<?php
/**
 * Plugin entry point.
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion;

use Performant\ImageConversion\Core;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Convert\UploadHook::register();
		Core\Jobs::init();
		Batch\BulkRun::register();
		Files\Remover::register();
		Files\Checker::register();
		Serve\Rewriter::register();
		Rest\Routes::register();
		Admin\Screen::register();
		add_filter( 'debug_information', array( self::class, 'debug_information' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'webp-avif', Cli\Command::class );
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfconv_loaded' );
	}

	/**
	 * Adds this plugin's section to Site Health → Info.
	 *
	 * @param array<string, mixed> $info Sections.
	 * @return array<string, mixed>
	 */
	public static function debug_information( $info ) {
		return Core\Diagnostics::debug_information( (array) $info, 'performant-webp-and-avif-converter', 'Performant WebP and AVIF Converter', Core\DiagnosticFacts::sections() );
	}
}
