<?php
/**
 * Scope: whether this request is a public front-end render, the only place markup may be rewritten (SPEC §6.8, component 11).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Serve;

/**
 * Answers one question for the rewriter: is this a public front-end page?
 */
final class Scope {

	/**
	 * True only for a page a visitor sees on the public front end.
	 *
	 * Computed on each call: a few function checks, no option, meta or database read.
	 * The Customizer preview and a logged-in administrator on the front end count as public,
	 * because the preview must show what visitors will get. The embed iframe does not, because
	 * other sites read it the way they read a feed.
	 *
	 * @return bool
	 */
	public static function is_public_render(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( self::is_machine_request() ) {
			return false;
		}
		return ! ( is_feed() || is_embed() );
	}

	/**
	 * REST, JSON, XML-RPC and WP-CLI requests never get rewritten markup.
	 *
	 * @return bool
	 */
	private static function is_machine_request(): bool {
		if ( wp_is_serving_rest_request() || wp_is_json_request() ) {
			return true;
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return true;
		}
		return defined( 'WP_CLI' ) && WP_CLI;
	}
}
