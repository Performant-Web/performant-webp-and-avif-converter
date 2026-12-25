<?php
/**
 * Covers Serve\Scope: rewriting happens only on a public front-end render (SPEC F5, §6.8).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Serve\Scope;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Scope tests.
 */
class ScopeTest extends WP_UnitTestCase {

	public function test_front_page_is_public_render() {
		$this->go_to( home_url() );
		$this->assertTrue( Scope::is_public_render() );
	}

	public function test_admin_screen_is_not_public_render() {
		set_current_screen( 'dashboard' );
		$this->assertFalse( Scope::is_public_render() );
	}

	public function test_ajax_is_not_public_render() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertFalse( Scope::is_public_render() );
		remove_filter( 'wp_doing_ajax', '__return_true' );
	}

	public function test_feed_is_not_public_render() {
		$this->go_to( get_feed_link() );
		$this->assertFalse( Scope::is_public_render() );
	}

	/**
	 * WordPress reads REST_REQUEST, a constant that cannot be undone, so this case runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_request_is_not_public_render() {
		$seen = null;

		define( 'REST_REQUEST', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		// The server has already booted for this test process, so register the probe route directly.
		rest_get_server();
		register_rest_route(
			'performant-image-conversion/v1',
			'/scope-probe',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function () use ( &$seen ) {
					$seen = Scope::is_public_render();
					return array();
				},
			)
		);

		rest_do_request( new WP_REST_Request( 'GET', '/performant-image-conversion/v1/scope-probe' ) );

		$this->assertFalse( $seen );
	}

	public function test_cron_is_not_public_render() {
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->assertFalse( Scope::is_public_render() );
		remove_filter( 'wp_doing_cron', '__return_true' );
	}

	public function test_embed_is_not_public_render() {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->go_to( get_post_embed_url( $post_id ) );
		$this->assertFalse( Scope::is_public_render() );
	}
}
