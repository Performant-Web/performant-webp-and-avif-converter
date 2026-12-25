<?php
/**
 * Every REST route refuses anyone without manage_options and changes nothing (SPEC §13).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Core\Rest's capability check on all nine routes.
 */
class PermissionsTest extends WP_UnitTestCase {

	/**
	 * Method and path of every route.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function routes(): array {
		return array(
			'status'     => array( 'GET', '/status' ),
			'probe'      => array( 'POST', '/probe' ),
			'run'        => array( 'POST', '/run' ),
			'cancel'     => array( 'POST', '/run/cancel' ),
			'run status' => array( 'GET', '/run' ),
			'skipped'    => array( 'GET', '/skipped' ),
			'remove'     => array( 'POST', '/remove' ),
			'check'      => array( 'POST', '/check' ),
			'settings'   => array( 'POST', '/settings' ),
		);
	}

	/**
	 * Everything of ours that is stored.
	 *
	 * @return array<string, mixed>
	 */
	private function snapshot(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$options = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '%perfconv%'", ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$meta = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE '%perfconv%'", ARRAY_A );
		return array( $options, $meta );
	}

	/**
	 * Calls each route as a user (0 is logged out) and checks the refusal and that nothing changed.
	 *
	 * @param int $user User ID, or 0.
	 * @param int $status Expected status.
	 */
	private function assert_refused( int $user, int $status ): void {
		update_option( Settings::OPTION, array( 'on_upload' => false ) );
		$id = Attachments::create( 'photo.jpg' );
		wp_set_current_user( $user );
		rest_get_server();
		$before = $this->snapshot();

		foreach ( $this->routes() as $name => $route ) {
			$request = new WP_REST_Request( $route[0], '/performant-image-conversion/v1' . $route[1] );
			$request->set_param( 'id', $id );
			$request->set_param( 'all', true );
			$request->set_param( 'webp_quality', 50 );
			$response = rest_do_request( $request );
			$this->assertSame( $status, $response->get_status(), $name );
		}
		$this->assertSame( $before, $this->snapshot() );
	}

	public function test_logged_out_gets_401_everywhere() {
		$this->assert_refused( 0, 401 );
	}

	public function test_subscriber_gets_403_everywhere() {
		$this->assert_refused( self::factory()->user->create( array( 'role' => 'subscriber' ) ), 403 );
	}

	public function test_editor_gets_403_everywhere() {
		$this->assert_refused( self::factory()->user->create( array( 'role' => 'editor' ) ), 403 );
	}
}
